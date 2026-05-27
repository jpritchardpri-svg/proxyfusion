<?php
/** @var string $connectionError */
/** @var list<string> $sectionErrors */
/** @var array<string, mixed>|null $currentInstance */
?>

<div class="alert alert--error" role="alert">
    <p><strong><?= e($connectionError) ?></strong></p>
    <?php if (!empty($sectionErrors ?? [])): ?>
        <ul class="error-list">
            <?php foreach ($sectionErrors as $sectionError): ?>
                <li><?= e($sectionError) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if (!empty($currentInstance) && is_array($currentInstance)): ?>
        <p class="text-muted text-small">
            Active instance:
            <strong><?= e((string) $currentInstance['name']) ?></strong>
            (<?= e((string) $currentInstance['host']) ?>:<?= (int) $currentInstance['port'] ?>,
            user <?= e((string) $currentInstance['username']) ?>)
        </p>
    <?php endif; ?>
    <p class="text-muted text-small">
        Confirm ProxySQL is listening on port 6032, credentials match <code>admin-admin_credentials</code>,
        use <code>127.0.0.1</code> instead of <code>localhost</code>, and verify SELinux allows outbound access
        (<code>httpd_can_network_connect_db</code> and <code>httpd_can_network_connect</code>).
    </p>
</div>
