<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Exceptions\DomainException;
use App\Models\McpAccessToken;
use App\Models\VideoProject;
use App\Models\YoutubeChannel;
use App\Services\ApiTokenService;
use App\Services\AuditLogger;
use App\Services\SecretFilter;
use App\Services\Tenancy\TenantAuthorizationService;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * Common guard for every tool: scope, role, validation, idempotency, audit and
 * secret filtering. Tools only say what they need and call application services.
 */
abstract class TenantTool extends Tool
{
    protected string $scope;

    /** Tools that change something accept an idempotency_key and are always audited. */
    protected bool $mutates = false;

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $input  validated
     * @return array<string, mixed>
     */
    abstract protected function execute(array $input): array;

    /** @return array<string, mixed> */
    protected function inputs(JsonSchema $schema): array
    {
        return [];
    }

    final public function schema(JsonSchema $schema): array
    {
        return [...$this->inputs($schema), ...($this->mutates ? ['idempotency_key' => $schema->string()->description('Optional unique key. Repeating a call with the same key returns the first result.')->max(100)] : [])];
    }

    final public function handle(Request $request): Response|ResponseFactory
    {
        $token = request()->attributes->get('api_token');
        $audit = app(AuditLogger::class);
        if (! $token instanceof McpAccessToken || ! in_array($this->scope, $token->scopes, true)) {
            $audit->record('mcp.denied', 'tool', $this->name(), ['scope' => $this->scope], 'mcp');

            return Response::error("This token lacks the {$this->scope} scope.");
        }

        try {
            app(TenantAuthorizationService::class)->authorize(Auth::user(), ApiTokenService::SCOPES[$this->scope]);
            $input = $request->validate([...$this->rules(), ...($this->mutates ? ['idempotency_key' => ['nullable', 'string', 'max:100']] : [])]);
            $result = $this->mutates && isset($input['idempotency_key']) ? $this->once($token, $input) : $this->execute($input);
            $audit->record('mcp.tool_called', 'tool', $this->name(), ['client' => $token->mcp_client_id], 'mcp');

            return Response::structured(app(SecretFilter::class)->clean($result));
        } catch (ModelNotFoundException) {
            // Identical for "does not exist" and "belongs to someone else".
            return $this->fail($audit, 'Not found.');
        } catch (ValidationException $e) {
            return $this->fail($audit, implode(' ', $e->validator->errors()->all()));
        } catch (LockTimeoutException) {
            return $this->fail($audit, 'The same request is still running.');
        } catch (DomainException|AuthorizationException $e) {
            return $this->fail($audit, $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return $this->fail($audit, 'The tool could not finish. Please try again later.');
        }
    }

    protected function project(string $id): VideoProject
    {
        return VideoProject::query()->findOrFail($id);
    }

    protected function channel(string $id): YoutubeChannel
    {
        return YoutubeChannel::query()->with('settings')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function once(McpAccessToken $token, array $input): array
    {
        $key = app(TenantContext::class)->cacheKey('mcp:'.hash('sha256', $token->mcp_client_id.'|'.$this->name().'|'.$input['idempotency_key']));

        return Cache::lock($key.':lock', 60)->block(5, function () use ($key, $input): array {
            $cached = Cache::get($key);
            if (is_array($cached)) {
                return $cached;
            }
            $result = $this->execute($input);
            Cache::put($key, $result, now()->addDay());

            return $result;
        });
    }

    private function fail(AuditLogger $audit, string $message): Response
    {
        $audit->record('mcp.tool_failed', 'tool', $this->name(), ['message' => $message], 'mcp');

        return Response::error(app(SecretFilter::class)->text($message));
    }
}
