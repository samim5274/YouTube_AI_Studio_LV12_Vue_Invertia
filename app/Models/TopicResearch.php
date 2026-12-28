<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TopicResearch extends TenantModel
{
    protected $table = 'topic_researches';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'key_facts' => 'array',
        ];
    }

    /** @return HasMany<ResearchSource, $this> */
    public function sources(): HasMany
    {
        return $this->hasMany(ResearchSource::class, 'topic_research_id');
    }
}
