<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YoutubeChannelSetting extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'made_for_kids' => 'boolean',
            'automation_enabled' => 'boolean',
            'burn_subtitles' => 'boolean',
        ];
    }

    /** @return BelongsTo<VoiceProfile, $this> */
    public function voiceProfile(): BelongsTo
    {
        return $this->belongsTo(VoiceProfile::class, 'voice_profile_id');
    }
}
