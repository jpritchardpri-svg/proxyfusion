<div class="auth-card">
    <div class="auth-card__header">
        <span class="auth-card__logo">⚡</span>
        <h1>ProxyFusion</h1>
        <p class="text-muted">Sign in to manage ProxySQL</p>
    </div>

    <form method="post" action="<?= url('/login') ?>" class="form">
        <?= $csrfField ?>
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required autocomplete="username" maxlength="64">
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required autocomplete="current-password" minlength="12">
        </div>
        <button type="submit" class="btn btn--primary btn--block">Sign In</button>
    </form>
</div>
