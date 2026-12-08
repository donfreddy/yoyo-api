<?php

namespace App\Services\Safety;

use App\Enums\DeviceRisk;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Keeps the findings the apps report in the X-Device-Risk header ("none" when clean) and, in restrict mode,
 * refuses going online, accepting rides and payouts from compromised devices. The header is a signal, not proof.
 */
class DeviceIntegrityService
{
    public const HEADER = 'X-Device-Risk';

    public const MODE_OFF = 'off';

    public const MODE_FLAG = 'flag';

    public const MODE_RESTRICT = 'restrict';

    public const MODES = [self::MODE_OFF, self::MODE_FLAG, self::MODE_RESTRICT];

    private const MAX_HEADER_LENGTH = 512;

    /** Saves the request's findings on the user when they changed and logs failed checks; skipped without the header or in "off" mode. */
    public function record(User $user, Request $request): void
    {
        // Builds without freeRASP send no header: nothing new is known, so the last report stays.
        if (! $request->headers->has(self::HEADER) || setting('security.device_integrity_mode') === self::MODE_OFF) {
            return;
        }

        $risks = self::parse((string) $request->header(self::HEADER));
        if ($user->device_risks_reported_at && $risks === ($user->device_risks ?? [])) {
            return;
        }

        $user->forceFill(['device_risks' => $risks ?: null, 'device_risks_reported_at' => now()])->save();
        if ($risks) {
            ActivityLog::record('device_risk', 'Device security checks failed: '.implode(', ', $risks), $user, ['risks' => $risks], $user);
        }
    }

    /** In restrict mode, throws a 403 listing the blocking findings on the user's phone; other modes always pass. */
    public function ensureTrusted(User $user): void
    {
        if (setting('security.device_integrity_mode') !== self::MODE_RESTRICT) {
            return;
        }

        $blocking = array_values(array_filter($user->device_risks ?? [], fn (string $code) => DeviceRisk::tryFrom($code)?->blocksSensitiveActions()));
        if ($blocking) {
            throw new ApiException(
                __('This action is not available because this phone failed its security checks (for example, it is rooted or the app was modified). Use an unmodified phone or contact support.'),
                403,
                'device_not_trusted',
                data: ['risks' => $blocking],
            );
        }
    }

    /** @return list<string> known codes, sorted; codes from newer app versions are ignored */
    public static function parse(string $header): array
    {
        $codes = explode(',', substr($header, 0, self::MAX_HEADER_LENGTH));
        $risks = array_unique(array_filter(array_map(fn (string $code) => DeviceRisk::tryFrom(trim($code))?->value, $codes)));
        sort($risks);

        return $risks;
    }
}
