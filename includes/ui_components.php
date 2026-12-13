<?php
declare(strict_types=1);

function theme_bootstrap_script(): void
{
    ?>
    <script>
        try {
            const savedTheme = localStorage.getItem('alaraz-theme');
            document.documentElement.dataset.theme = savedTheme === 'dark' ? 'dark' : 'light';
        } catch (error) {
            document.documentElement.dataset.theme = 'light';
        }
    </script>
    <?php
}

function theme_switch(): void
{
    ?>
    <button class="theme-toggle" type="button" role="switch" aria-checked="false" aria-label="Switch to dark mode" title="Switch theme">
        <span class="theme-indicator theme-sun" aria-hidden="true">☀</span>
        <span class="theme-track" aria-hidden="true"><span class="theme-knob"></span></span>
        <span class="theme-indicator theme-moon" aria-hidden="true">☾</span>
    </button>
    <?php
}

function logo_pull_cord(string $context = 'public', bool $includeTheme = false): void
{
    $isAdmin = $context === 'admin';
    $target = $isAdmin
        ? '/appdevalaraz/alaraz/'
        : '/appdevalaraz/alaraz/admin/login.php';
    $label = $isAdmin ? 'HOME' : 'ADMIN ONLY';
    ?>
    <div class="logo-cord-cluster<?= $includeTheme ? ' login-header-cluster' : '' ?>" data-context="<?= $isAdmin ? 'admin' : 'public' ?>">
        <a class="wordmark logo-pull-anchor" href="<?= $isAdmin ? '/appdevalaraz/alaraz/' : '#home' ?>" aria-label="<?= $isAdmin ? 'Return to public portfolio' : 'Home' ?>">E<span>.</span></a>
        <div class="pull-cord" data-pull-cord data-target="<?= e($target) ?>" data-label="<?= e($label) ?>">
            <span class="pull-cord-line" aria-hidden="true"></span>
            <button class="pull-cord-handle" type="button" aria-label="<?= e($label) ?>: pull down to navigate">
                <span class="pull-handle-label"><?= e($label) ?></span>
            </button>
        </div>
        <?php if ($includeTheme): ?>
            <div class="logo-theme-slot"><?php theme_switch(); ?></div>
        <?php endif; ?>
    </div>
    <?php
}
