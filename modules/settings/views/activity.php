<?php
?>
<div class="card">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
            <tbody>
            <?php if (empty($logs)): ?><tr><td colspan="6" class="text-center text-muted py-4">No activity yet.</td></tr><?php endif; ?>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td class="text-nowrap small"><?= e(date('M j, Y H:i', strtotime($log['created_at']))) ?></td>
                    <td><?= e($log['user_name'] ?? 'System') ?></td>
                    <td><span class="badge bg-light text-dark border"><?= e($log['action']) ?></span></td>
                    <td class="small text-muted"><?= e(($log['entity_type'] ?? '') . ($log['entity_id'] ? ' #' . $log['entity_id'] : '')) ?></td>
                    <td class="small text-muted"><?= e($log['details'] ?? '') ?></td>
                    <td class="small text-muted"><?= e($log['ip_address'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
