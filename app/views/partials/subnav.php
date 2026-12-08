<?php
/** @var array<int, array{label: string, route: string, params?: array, active?: bool}> $subnav */
?>
<div class="sr-subnav">
    <?php foreach ($subnav as $item): ?>
        <a href="<?= url($item['route'], $item['params'] ?? []) ?>" class="<?= !empty($item['active']) ? 'active' : '' ?>">
            <?= e($item['label']) ?>
        </a>
    <?php endforeach; ?>
</div>
