<?php
declare(strict_types=1);
namespace App;

final class Audit
{
    public static function log(int $actorId, string $action, string $entity, ?int $entityId, array $details = []): void
    {
        Db::pdo()->prepare('INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, details, ip_address)
                            VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$actorId, $action, $entity, $entityId, json_encode($details), Http::ip()]);
    }
}
