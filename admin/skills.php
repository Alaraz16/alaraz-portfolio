<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$edit = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($action === 'delete' && $id) {
        $pdo->prepare('DELETE FROM skills WHERE id = :id')->execute(['id' => $id]);
        flash('success', 'Skill removed.');
        header('Location: skills.php');
        exit;
    }
    $name = trim((string) ($_POST['skill_name'] ?? ''));
    $category = trim((string) ($_POST['category'] ?? ''));
    $proficiency = filter_var($_POST['proficiency'] ?? null, FILTER_VALIDATE_INT);
    $description = trim((string) ($_POST['description'] ?? ''));
    if ($name === '' || mb_strlen($name) > 120 || $category === '' || mb_strlen($category) > 100 || $proficiency === false || $proficiency < 1 || $proficiency > 100) {
        $error = 'Enter a skill and category, and choose a proficiency from 1 to 100.';
    } else {
        if ($id) {
            $statement = $pdo->prepare('UPDATE skills SET skill_name=:name, category=:category, proficiency=:proficiency, description=:description WHERE id=:id');
            $statement->execute(['name' => $name, 'category' => $category, 'proficiency' => $proficiency, 'description' => $description, 'id' => $id]);
            flash('success', 'Skill updated.');
        } else {
            $statement = $pdo->prepare('INSERT INTO skills (skill_name, category, proficiency, description) VALUES (:name, :category, :proficiency, :description)');
            $statement->execute(['name' => $name, 'category' => $category, 'proficiency' => $proficiency, 'description' => $description]);
            flash('success', 'Skill added.');
        }
        header('Location: skills.php');
        exit;
    }
    $edit = ['id' => $id, 'skill_name' => $name, 'category' => $category, 'proficiency' => $proficiency, 'description' => $description];
}
if (!$edit && isset($_GET['edit'])) {
    $statement = $pdo->prepare('SELECT * FROM skills WHERE id = :id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $edit = $statement->fetch() ?: null;
}
$skills = $pdo->query('SELECT * FROM skills ORDER BY category, skill_name')->fetchAll();

admin_header('Skills');
?>
<section class="page-heading"><p class="eyebrow">YOUR PRACTICE</p><h1>Skills</h1><p>Show visitors the tools and strengths you bring to your work.</p></section>
<?php if ($error): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
<section class="panel">
    <h2><?= $edit ? 'Edit skill' : 'Add a skill' ?></h2>
    <form class="admin-form" method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= e((string) ($edit['id'] ?? '')) ?>">
        <div class="form-grid">
            <label>Skill name<input name="skill_name" value="<?= e($edit['skill_name'] ?? '') ?>" required maxlength="120"></label>
            <label>Category<input name="category" value="<?= e($edit['category'] ?? '') ?>" placeholder="Design, Development…" required maxlength="100"></label>
            <label>Proficiency (1–100)<input type="number" name="proficiency" min="1" max="100" value="<?= e((string) ($edit['proficiency'] ?? 75)) ?>" required></label>
            <label>Description<input name="description" value="<?= e($edit['description'] ?? '') ?>"></label>
        </div>
        <button class="admin-button" type="submit">Save skill <span>→</span></button>
        <?php if ($edit): ?><a class="cancel-link" href="skills.php">Cancel edit</a><?php endif; ?>
    </form>
</section>
<section class="panel table-panel"><h2>Published skills <span class="count-badge"><?= count($skills) ?></span></h2>
    <?php if ($skills): ?><div class="table-wrap"><table><thead><tr><th>Skill</th><th>Category</th><th>Proficiency</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($skills as $skill): ?><tr><td><strong><?= e($skill['skill_name']) ?></strong></td><td><?= e($skill['category']) ?></td><td><?= (int) $skill['proficiency'] ?>%</td><td class="table-actions"><a href="?edit=<?= (int) $skill['id'] ?>">Edit</a><form method="post" onsubmit="return confirm('Delete this skill?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int) $skill['id'] ?>"><input type="hidden" name="action" value="delete"><button class="delete-link" type="submit">Delete</button></form></td></tr><?php endforeach; ?>
    </tbody></table></div><?php else: ?><p class="empty-note">No skills added yet.</p><?php endif; ?>
</section>
<?php admin_footer(); ?>
