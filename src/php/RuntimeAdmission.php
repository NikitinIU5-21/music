<?php
declare(strict_types=1);
namespace MyVocalDiary;

use Closure;
use RuntimeException;
use SharedPlatform\MaintenanceBarrier\FilesystemMaintenanceGate;

/** Runtime may acquire a shared lease, never authorize maintenance or provisioning. */
final class RuntimeAdmission
{
    public static function withRuntime(array $config, Closure $work): mixed
    {
        $root=$config['maintenanceGateRoot']??null;
        if(!is_string($root)||$root===''||($config['applicationId']??null)!=='myvocaldiary')
            throw new RuntimeException('Maintenance admission unavailable');
        return (new FilesystemMaintenanceGate($root,'myvocaldiary',static fn(array $request): bool=>false))->withRuntime($work);
    }
}
