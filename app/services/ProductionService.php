<?php

namespace App\Services;

use App\Core\ActivityLog;
use App\Core\Database;

/**
 * Production workflow for existing production_jobs rows.
 *
 * A job's status is separate from its order status and from payment status.
 * Starting a job never deducts material stock; material issuing stays an
 * explicit action in the existing production issue flow.
 */
class ProductionService
{
    public const STATUSES = ['not_started', 'in_progress', 'on_hold', 'completed'];

    /** Server-side transition rules. */
    public const TRANSITIONS = [
        'not_started' => ['in_progress', 'on_hold'],
        'in_progress' => ['on_hold', 'completed'],
        'on_hold'     => ['in_progress'],
        'completed'   => ['in_progress'],
    ];

    /** @return array{total: int, completed: int, is_complete: bool, percent: float} */
    public static function orderSummary(int $orderId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN pj.status = 'completed' THEN 1 ELSE 0 END), 0) AS completed
             FROM production_jobs pj
             JOIN order_items oi ON oi.id = pj.order_item_id
             WHERE oi.order_id = ?"
        );
        $stmt->execute([$orderId]);
        $row = $stmt->fetch();
        $total = (int) $row['total'];
        $completed = (int) $row['completed'];
        return [
            'total' => $total,
            'completed' => $completed,
            'is_complete' => $total > 0 && $completed >= $total,
            'percent' => $total > 0 ? round($completed / $total * 100, 1) : 0.0,
        ];
    }

    /**
     * Update a job's status and production metadata with validated transitions.
     *
     * @param array{start_date?: ?string, expected_date?: ?string, completion_date?: ?string, assigned_to?: int|string|null} $meta
     * @return array{from: string, to: string, action: string, order_id: int, summary: array}
     */
    public static function changeStatus(int $jobId, string $target, array $meta): array
    {
        if (!in_array($target, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid production status.');
        }

        return Database::transaction(function () use ($jobId, $target, $meta) {
            $pdo = Database::connection();
            $stmt = $pdo->prepare(
                'SELECT pj.*, oi.order_id FROM production_jobs pj
                 JOIN order_items oi ON oi.id = pj.order_item_id
                 WHERE pj.id = ? FOR UPDATE'
            );
            $stmt->execute([$jobId]);
            $job = $stmt->fetch();
            if (!$job) {
                throw new \InvalidArgumentException('Production job not found.');
            }

            $current = $job['status'];
            if ($target !== $current && !in_array($target, self::TRANSITIONS[$current] ?? [], true)) {
                throw new \InvalidArgumentException(
                    'A ' . production_status_label($current) . ' job cannot be changed to ' . production_status_label($target) . '.'
                );
            }

            $start = array_key_exists('start_date', $meta)
                ? self::normalizeDate($meta['start_date'], 'start date')
                : $job['start_date'];
            $expected = array_key_exists('expected_date', $meta)
                ? self::normalizeDate($meta['expected_date'], 'expected completion date')
                : $job['expected_date'];
            $completion = array_key_exists('completion_date', $meta)
                ? self::normalizeDate($meta['completion_date'], 'completion date')
                : $job['completion_date'];
            $assigned = array_key_exists('assigned_to', $meta)
                ? ((int) ($meta['assigned_to'] ?? 0) ?: null)
                : ((int) ($job['assigned_to'] ?? 0) ?: null);

            if ($assigned !== null) {
                $user = $pdo->prepare('SELECT id FROM users WHERE id = ? AND is_active = 1');
                $user->execute([$assigned]);
                if (!$user->fetch()) {
                    throw new \InvalidArgumentException('Choose an active user to assign.');
                }
            }

            if (in_array($target, ['in_progress', 'completed'], true) && !$start) {
                $start = today();
            }
            if ($target === 'completed' && !$completion) {
                $completion = $job['completion_date'] ?: today();
            }
            if ($target !== 'completed' && $current === 'completed') {
                $completion = null; // reopen: history keeps the old completion event
            }

            $pdo->prepare(
                'UPDATE production_jobs
                 SET status = ?, start_date = ?, expected_date = ?, completion_date = ?, assigned_to = ?
                 WHERE id = ?'
            )->execute([$target, $start, $expected, $completion, $assigned, $jobId]);

            $action = match (true) {
                $current === $target => 'production_updated',
                $target === 'in_progress' && $current === 'not_started' => 'production_started',
                $target === 'in_progress' && $current === 'on_hold' => 'production_resumed',
                $target === 'in_progress' && $current === 'completed' => 'production_reopened',
                $target === 'on_hold' => 'production_held',
                $target === 'completed' => 'production_completed',
                default => 'production_status',
            };
            ActivityLog::record($action, 'production_job', $jobId, $current . ' -> ' . $target);

            return [
                'from' => $current,
                'to' => $target,
                'action' => $action,
                'order_id' => (int) $job['order_id'],
                'summary' => self::orderSummary((int) $job['order_id']),
            ];
        });
    }

    /** Append a note. Earlier notes are never overwritten. */
    public static function addNote(int $jobId, string $note, ?int $userId): int
    {
        $note = trim($note);
        if ($note === '') {
            throw new \InvalidArgumentException('Enter a note.');
        }
        if (mb_strlen($note) > 2000) {
            throw new \InvalidArgumentException('The note is too long (maximum 2000 characters).');
        }

        return Database::transaction(function () use ($jobId, $note, $userId) {
            $pdo = Database::connection();
            $job = $pdo->prepare('SELECT id FROM production_jobs WHERE id = ?');
            $job->execute([$jobId]);
            if (!$job->fetch()) {
                throw new \InvalidArgumentException('Production job not found.');
            }
            $pdo->prepare(
                'INSERT INTO production_job_notes (production_job_id, note, created_by) VALUES (?, ?, ?)'
            )->execute([$jobId, $note, $userId]);
            $noteId = (int) $pdo->lastInsertId();
            ActivityLog::record('production_note', 'production_job', $jobId, mb_substr($note, 0, 120));
            return $noteId;
        });
    }

    /** Update the job's production instructions (separate from the notes trail). */
    public static function updateInstructions(int $jobId, ?string $instructions): void
    {
        $instructions = $instructions !== null && trim($instructions) !== '' ? trim($instructions) : null;
        $stmt = Database::connection()->prepare('SELECT id FROM production_jobs WHERE id = ?');
        $stmt->execute([$jobId]);
        if (!$stmt->fetch()) {
            throw new \InvalidArgumentException('Production job not found.');
        }
        Database::connection()->prepare('UPDATE production_jobs SET notes = ? WHERE id = ?')
            ->execute([$instructions, $jobId]);
        ActivityLog::record('production_instructions', 'production_job', $jobId, 'Production instructions updated');
    }

    private static function normalizeDate(?string $value, string $label): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $date = \DateTime::createFromFormat('Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Enter a valid ' . $label . '.');
        }
        return $value;
    }
}
