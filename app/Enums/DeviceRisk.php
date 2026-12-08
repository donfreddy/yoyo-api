<?php

namespace App\Enums;

/** Security findings the apps' freeRASP checks report in the X-Device-Risk header. */
enum DeviceRisk: string
{
    use HasEnumHelpers;

    case PrivilegedAccess = 'privileged_access';
    case Hooks = 'hooks';
    case AppIntegrity = 'app_integrity';
    case Debugger = 'debugger';
    case Simulator = 'simulator';
    case MultiInstance = 'multi_instance';
    case UnofficialStore = 'unofficial_store';
    case LocationSpoofing = 'location_spoofing';
    case DevMode = 'dev_mode';
    case AdbEnabled = 'adb_enabled';
    case Bootloader = 'bootloader';

    /** Plain wording for the admin's device security line (overrides the generic "snake_case → Title Case" helper). */
    public function label(): string
    {
        return match ($this) {
            self::PrivilegedAccess => 'Rooted / jailbroken',
            self::Hooks => 'Hooking framework',
            self::AppIntegrity => 'Modified app',
            self::Debugger => 'Debugger attached',
            self::Simulator => 'Emulator',
            self::MultiInstance => 'Cloned app',
            self::UnofficialStore => 'Not installed from a store',
            self::LocationSpoofing => 'Location spoofing app',
            self::DevMode => 'Developer mode',
            self::AdbEnabled => 'USB debugging',
            self::Bootloader => 'Unlocked bootloader',
        };
    }

    /** Findings that mean the app or OS can't be trusted. The rest are common on custom ROMs and dev phones. */
    public function blocksSensitiveActions(): bool
    {
        return in_array($this, [self::PrivilegedAccess, self::Hooks, self::AppIntegrity, self::Debugger, self::Simulator, self::MultiInstance], true);
    }
}
