<?php
/**
 * Shared row-level audit tracking helpers for expenses and student fees.
 */

function ensureAuditColumns(PDO $pdo, string $table): void {
    $existing = $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
    $alterParts = [];

    if (!in_array('created_by', $existing, true)) {
        $alterParts[] = "ADD COLUMN `created_by` VARCHAR(100) DEFAULT NULL";
    }
    if (!in_array('created_at', $existing, true)) {
        $alterParts[] = "ADD COLUMN `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP";
    }
    if (!in_array('updated_by', $existing, true)) {
        $alterParts[] = "ADD COLUMN `updated_by` VARCHAR(100) DEFAULT NULL";
    }
    if (!in_array('updated_at', $existing, true)) {
        $alterParts[] = "ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT NULL";
    }

    if (!empty($alterParts)) {
        $pdo->exec("ALTER TABLE `{$table}` " . implode(', ', $alterParts));
    }
}

function ensureAuditSchema(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `audit_logs` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `academic_year` VARCHAR(20) NOT NULL DEFAULT '26-27',
            `entity_type` VARCHAR(40) NOT NULL,
            `entity_id` INT NOT NULL,
            `action_type` VARCHAR(20) NOT NULL,
            `details` TEXT NOT NULL,
            `performed_by` VARCHAR(100) NOT NULL DEFAULT '',
            `performed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_audit_lookup` (`entity_type`, `entity_id`, `academic_year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    foreach (['expense_categories', 'monthly_expenses', 'students'] as $table) {
        ensureAuditColumns($pdo, $table);
    }
}

function recordAuditLog(
    PDO $pdo,
    string $ay,
    string $entityType,
    int $entityId,
    string $actionType,
    string $details,
    string $username
): void {
    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (academic_year, entity_type, entity_id, action_type, details, performed_by)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$ay, $entityType, $entityId, $actionType, $details, $username]);
}

function fetchAuditLogsMap(PDO $pdo, string $ay, string $entityType): array {
    $stmt = $pdo->prepare("
        SELECT entity_id, action_type, details, performed_by,
               DATE_FORMAT(performed_at, '%d-%b-%Y %h:%i %p') AS performed_at_fmt
        FROM audit_logs
        WHERE academic_year = ? AND entity_type = ?
        ORDER BY id DESC
    ");
    $stmt->execute([$ay, $entityType]);

    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $eid = (int)$row['entity_id'];
        $map[$eid][] = [
            'action_type' => $row['action_type'],
            'details' => $row['details'],
            'performed_by' => $row['performed_by'],
            'performed_at_fmt' => $row['performed_at_fmt'],
        ];
    }
    return $map;
}

function formatAuditTimestamp(?string $ts): string {
    if (!$ts) {
        return '';
    }
    $time = strtotime($ts);
    return $time !== false ? date('d-M-y h:i A', $time) : $ts;
}
