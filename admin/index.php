<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$counts = [
    'Projects' => (int) $pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn(),
    'Skills' => (int) $pdo->query('SELECT COUNT(*) FROM skills')->fetchColumn(),
    'Experiences' => (int) $pdo->query('SELECT COUNT(*) FROM experience')->fetchColumn(),
];
$person = $pdo->query('SELECT full_name, professional_title, course, section, email, profile_image FROM personal_info ORDER BY id LIMIT 1')->fetch();
$recentProjects = $pdo->query('SELECT project_title, project_category, created_at FROM projects ORDER BY created_at DESC LIMIT 5')->fetchAll();

admin_header('Dashboard');
?>
<section class="page-heading dashboard-welcome">
    <div><p class="eyebrow">YOUR CREATIVE WORKSPACE</p><h1>Welcome back, <?= e($_SESSION['admin_username'] ?? 'admin') ?>.</h1><p>Manage your portfolio and keep your story up to date.</p></div>
</section>
<section class="stat-grid" aria-label="Portfolio statistics">
    <?php foreach ($counts as $label => $count): ?><article class="stat-card"><span><?= e($label) ?></span><strong><?= $count ?></strong><small>Published <?= strtolower(e($label)) ?></small></article><?php endforeach; ?>
    <article class="stat-card profile-status"><span>Personal information</span><strong><?= $person ? 'Complete' : 'Not set' ?></strong><small><?= $person ? 'Profile is connected to your site' : 'Add your profile to get started' ?></small></article>
</section>
<section class="dashboard-grid">
    <article class="panel profile-preview">
        <div class="panel-heading"><div><p class="eyebrow">PROFILE OVERVIEW</p><h2><?= e($person['full_name'] ?? 'Personal profile') ?></h2></div>
            <?php $dashboardProfileUrl = uploaded_file_url($person['profile_image'] ?? null, '..'); ?>
            <?php if ($dashboardProfileUrl): ?><img class="dashboard-avatar" src="<?= e($dashboardProfileUrl) ?>" alt="Profile image"><?php else: ?><span class="dashboard-avatar avatar-initials">EA</span><?php endif; ?>
        </div>
        <p><?= e($person['professional_title'] ?? 'Add your professional title.') ?></p>
        <?php if (!empty($person['course'])): ?><div class="profile-meta"><span><?= e($person['course']) ?></span><?php if (!empty($person['section'])): ?><span><?= e($person['section']) ?></span><?php endif; ?></div><?php endif; ?>
        <a class="admin-text-link" href="personal.php">Manage personal information ↗</a>
    </article>
    <article class="panel quick-links"><p class="eyebrow">QUICK MANAGEMENT</p>
        <a href="personal.php"><span>Personal information</span><span>Update profile →</span></a>
        <a href="skills.php"><span>Skills</span><span>Manage skills →</span></a>
        <a href="projects.php"><span>Projects</span><span>Add or edit →</span></a>
        <a href="experience.php"><span>Experience</span><span>Manage entries →</span></a>
        <a href="account.php"><span>Account settings</span><span>Credentials →</span></a>
    </article>
</section>
<section class="panel recent-panel"><div class="panel-heading"><div><p class="eyebrow">LATEST WORK</p><h2>Recent projects</h2></div><a class="admin-text-link" href="projects.php">Manage projects ↗</a></div>
    <?php if ($recentProjects): ?><div class="table-wrap"><table><thead><tr><th>Project</th><th>Category</th><th>Added</th><th></th></tr></thead><tbody>
        <?php foreach ($recentProjects as $project): ?><tr><td><strong><?= e($project['project_title']) ?></strong></td><td><?= e($project['project_category']) ?></td><td><?= e(date('M j, Y', strtotime($project['created_at']))) ?></td><td><a class="table-link" href="projects.php">Edit</a></td></tr><?php endforeach; ?>
    </tbody></table></div><?php else: ?><p class="empty-note">No projects yet. Add your first project when you are ready.</p><?php endif; ?>
</section>
<div class="dashboard-footnote">Dashboard content is private. Changes you save are reflected on your public portfolio.</div>
<?php admin_footer(); ?>
