# AI providers

| Provider | Used for | Default model |
|---|---|---|
| OpenAI | Text, web research, images | `gpt-6.1-terra`, `gpt-image-2.6-flare` |
| ElevenLabs | Narration | `eleven_v4` (supports Bangla) |
| Replicate | Video clips | `prunaai/p-video` |

The adapters follow each provider's documentation as read on 2026-12-28, and the tests use faked responses. **No adapter has been run against a real account yet.** Use **Test connection** first, then make one Short with automatic publishing turned off.

## Whose account pays

- **Platform keys** come from `OPENAI_API_KEY`, `ELEVENLABS_API_KEY` and `REPLICATE_API_TOKEN`. Customers pay with credits.
- **Customer keys** are entered under **AI providers**. They are encrypted, only the last four characters are ever shown, and AI steps cost no credits.

If a provider fails, the next one for the same task takes over, as long as the same side pays. A failing customer key never moves work onto platform credits. At present there is only one provider for each kind of task, so fallback starts to matter when you add a second.

## Commercial use

A video is held until somebody confirms that the provider account allows commercial use:

- Platform keys: **Platform admin > Platform settings**
- Customer keys: the checkbox on the provider's card. Changing the key clears it.

Confirm this from your contract. The software cannot check it for you.

## Prices

Set prices under **Platform admin > Platform settings**, in millionths of a US dollar. They are used for cost reports only.

ElevenLabs prices depend on the contract and start at **zero**, so its cost shows as nothing until you enter it.

## Adding a provider

1. Write an adapter in `app/Services/Ai/Providers` that implements the matching contract.
2. Add it to `ProviderManager::ADAPTERS`.
3. Add its key to `config/services.php` and its models to `PlatformSeeder`.
4. Add tests with faked responses.

Any download address returned by a provider must be checked against that provider's own hosts, as `ReplicateProvider` does.
