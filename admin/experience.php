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
        $pdo->prepare('DELETE FROM experience WHERE id=:id')->execute(['id' => $id]);
        flash('success', 'Experience entry removed.');
        header('Location: experience.php');
        exit;
    }
    $values = [
        'title' => trim((string) ($_POST['title'] ?? '')),
        'organization' => trim((string) ($_POST['organization'] ?? '')),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'start_date' => trim((string) ($_POST['start_date'] ?? '')),
        'end_date' => trim((string) ($_POST['end_date'] ?? '')),
    ];
    $dateValid = is_valid_date($values['start_date']);
    $endDateValid = $values['end_date'] === '' || is_valid_date($values['end_date']);
    if (
        $values['title'] === ''
        || mb_strlen($values['title']) > 180
        || $values['organization'] === ''
        || mb_strlen($values['organization']) > 180
        || !$dateValid
        || !$endDateValid
    ) {
        $error = 'Title, organization, and valid start/end dates are required.';
    } elseif ($values['end_date'] !== '' && $values['end_date'] < $values['start_date']) {
        $error = 'The end date must be on or after the start date.';
    } else {
        $values['end_date'] = $values['end_date'] ?: null;
        if ($id) {
            $statement = $pdo->prepare('UPDATE experience SET title=:title, organization=:organization, description=:description, start_date=:start_date, end_date=:end_date WHERE id=:id');
            $statement->execute($values + ['id' => $id]);
            flash('success', 'Experience entry updated.');
        } else {
            $statement = $pdo->prepare('INSERT INTO experience (title, organization, description, start_date, end_date) VALUES (:title, :organization, :description, :start_date, :end_date)');
            $statement->execute($values);
            flash('success', 'Experience entry added.');
        }
        header('Location: experience.php');
        exit;
    }
    $edit = $values + ['id' => $id];
}
if (!$edit && isset($_GET['edit'])) {
    $statement = $pdo->prepare('SELECT * FROM experience WHERE id=:id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $edit = $statement->fetch() ?: null;
}
$entries = $pdo->query('SELECT * FROM experience ORDER BY start_date DESC')->fetchAll();

admin_header('Experience');
?>
<section class="page-heading"><p class="eyebrow">THE PATH SO FAR</p><h1>Experience</h1><p>Share the experiences and education that have shaped your practice.</p></section>
<?php if ($error): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
<section class="panel"><h2><?= $edit ? 'Edit entry' : 'Add an entry' ?></h2>
    <form class="admin-form" method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= e((string) ($edit['id'] ?? '')) ?>">
        <div class="form-grid">
            <label>Title / qualification<input name="title" value="<?= e($edit['title'] ?? '') ?>" required maxlength="180"></label>
            <label>Organization / institution<input name="organization" value="<?= e($edit['organization'] ?? '') ?>" required maxlength="180"></label>
            <label>Start date<input type="date" name="start_date" value="<?= e($edit['start_date'] ?? '') ?>" required></label>
            <label>End date <span class="field-hint">Leave blank if ongoing</span><input type="date" name="end_date" value="<?= e($edit['end_date'] ?? '') ?>"></label>
            <label class="full-width">Description<textarea name="description" rows="4"><?= e($edit['description'] ?? '') ?></textarea></label>
        </div>
        <button class="admin-button" type="submit">Save entry <span>→</span></button><?php if ($edit): ?> <a class="cancel-link" href="experience.php">Cancel edit</a><?php endif; ?>
    </form>
</section>
<section class="panel table-panel"><h2>Published entries <span class="count-badge"><?= count($entries) ?></span></h2>
    <?php if ($entries): ?><div class="table-wrap"><table><thead><tr><th>Title</th><th>Organization</th><th>Period</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($entries as $entry): ?><tr><td><strong><?= e($entry['title']) ?></strong></td><td><?= e($entry['organization']) ?></td><td><?= e(date('Y', strtotime($entry['start_date']))) ?> — <?= $entry['end_date'] ? e(date('Y', strtotime($entry['end_date']))) : 'Present' ?></td><td class="table-actions"><a href="?edit=<?= (int) $entry['id'] ?>">Edit</a><form method="post" onsubmit="return confirm('Delete this entry?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int) $entry['id'] ?>"><input type="hidden" name="action" value="delete"><button class="delete-link" type="submit">Delete</button></form></td></tr><?php endforeach; ?>
    </tbody></table></div><?php else: ?><p class="empty-note">No experience entries added yet.</p><?php endif; ?>
</section>
<?php admin_footer(); ?>
