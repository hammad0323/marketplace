<?php
/** Writes th_display_audit_logs rows (same table and action names the existing API used). */

function ds_audit(string $action, string $entityType, ?int $entityId, $oldData = null, $newData = null, ?array $actor = null): void
{
    $actor = $actor ?? ($GLOBALS['ds_audit_actor'] ?? null);
    $actorType = $actor['actor'] ?? 'venue';
    $adminId = $actor['admin_id'] ?? null;
    $venueId = $actor['venue_id'] ?? null;
    db_exec(
        'INSERT INTO th_display_audit_logs (actor_type, admin_id, venue_id, action, entity_type, entity_id, old_data, new_data, ip_address)
         VALUES (?,?,?,?,?,?,?,?,?)',
        'siississs',
        [
            $actorType,
            $adminId,
            $venueId,
            $action,
            $entityType,
            $entityId,
            $oldData === null ? null : (is_string($oldData) ? $oldData : ds_json_encode($oldData)),
            $newData === null ? null : (is_string($newData) ? $newData : ds_json_encode($newData)),
            ds_client_ip(),
        ]
    );
}
