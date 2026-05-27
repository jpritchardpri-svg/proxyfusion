<div class="auth-card">
    <div class="auth-card__header">
        <span class="auth-card__logo">⚡</span>
        <h1>ProxyFusion</h1>
        <p class="text-muted">Sign in to manage ProxySQL</p>
        <?php if (($usesLdap ?? false) && ($authDriver ?? 'local') === 'ldap'): ?>
            <p class="text-muted text-small">Sign in with your FreeIPA account.</p>
        <?php elseif (($usesLdap ?? false) && ($authDriver ?? 'local') === 'ldap_or_local'): ?>
            <p class="text-muted text-small">Sign in with FreeIPA or the local administrator account.</p>
        <?php endif; ?>
    </div>

    <form method="post" action="<?= url('/login') ?>" class="form">
        <?= $csrfField ?>
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required autocomplete="username" maxlength="64">
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required autocomplete="current-password" minlength="<?= ($usesLdap ?? false) && ($authDriver ?? 'local') === 'ldap' ? 1 : 12 ?>">
        </div>
        <button type="submit" class="btn btn--primary btn--block">Sign In</button>
    </form>
</div>
