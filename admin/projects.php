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
        $statement = $pdo->prepare('SELECT project_image, project_attachment_path FROM projects WHERE id=:id');
        $statement->execute(['id' => $id]);
        $project = $statement->fetch();
        if ($project) {
            $pdo->prepare('DELETE FROM projects WHERE id=:id')->execute(['id' => $id]);
            remove_uploaded_file($project['project_image'] ?: null);
            remove_uploaded_file($project['project_attachment_path'] ?: null);
            flash('success', 'Project removed.');
        }
        header('Location: projects.php');
        exit;
    }
    if ($action === 'delete_attachment' && $id) {
        $statement = $pdo->prepare('SELECT project_attachment_path FROM projects WHERE id=:id');
        $statement->execute(['id' => $id]);
        $attachmentPath = $statement->fetchColumn() ?: null;
        $pdo->prepare('UPDATE projects SET project_attachment_path=NULL, project_attachment_name=NULL, project_attachment_mime=NULL, project_attachment_size=NULL WHERE id=:id')->execute(['id' => $id]);
        remove_uploaded_file($attachmentPath);
        flash('success', 'Project attachment removed.');
        header('Location: projects.php?edit=' . $id);
        exit;
    }

    $values = [
        'project_title' => trim((string) ($_POST['project_title'] ?? '')),
        'project_description' => trim((string) ($_POST['project_description'] ?? '')),
        'project_category' => trim((string) ($_POST['project_category'] ?? '')),
        'technologies' => trim((string) ($_POST['technologies'] ?? '')),
        'project_url' => trim((string) ($_POST['project_url'] ?? '')),
    ];
    $currentProject = null;
    if ($id) {
        $statement = $pdo->prepare('SELECT * FROM projects WHERE id=:id');
        $statement->execute(['id' => $id]);
        $currentProject = $statement->fetch() ?: null;
    }
    $currentImage = (string) ($currentProject['project_image'] ?? '');
    $currentAttachment = [
        'path' => $currentProject['project_attachment_path'] ?? null,
        'name' => $currentProject['project_attachment_name'] ?? null,
        'mime' => $currentProject['project_attachment_mime'] ?? null,
        'size' => $currentProject['project_attachment_size'] ?? null,
    ];
    if ($id && !$currentProject) {
        $error = 'Project not found.';
    } elseif (
        $values['project_title'] === ''
        || mb_strlen($values['project_title']) > 180
        || $values['project_description'] === ''
        || $values['project_category'] === ''
        || mb_strlen($values['project_category']) > 100
        || mb_strlen($values['technologies']) > 255
        || mb_strlen($values['project_url']) > 500
    ) {
        $error = 'Project title, description, and category are required.';
    } elseif ($values['project_url'] !== '' && !is_valid_external_url($values['project_url'])) {
        $error = 'Enter a valid project URL beginning with http:// or https://.';
    } else {
        $newImage = null;
        $newAttachment = null;
        try {
            $values['project_image'] = upload_image('project_image', $currentImage ?: null);
            $newImage = $values['project_image'] !== $currentImage ? $values['project_image'] : null;
            $attachment = upload_project_attachment('project_attachment', $currentAttachment['path'] ? $currentAttachment : null);
            $newAttachment = $attachment && $attachment['path'] !== $currentAttachment['path'] ? $attachment['path'] : null;
            $values['project_attachment_path'] = $attachment['path'] ?? null;
            $values['project_attachment_name'] = $attachment['name'] ?? null;
            $values['project_attachment_mime'] = $attachment['mime'] ?? null;
            $values['project_attachment_size'] = $attachment['size'] ?? null;
            if ($id) {
                $statement = $pdo->prepare('UPDATE projects SET project_title=:project_title, project_description=:project_description, project_category=:project_category, technologies=:technologies, project_image=:project_image, project_url=:project_url, project_attachment_path=:project_attachment_path, project_attachment_name=:project_attachment_name, project_attachment_mime=:project_attachment_mime, project_attachment_size=:project_attachment_size WHERE id=:id');
                $statement->execute($values + ['id' => $id]);
                if ($currentImage !== $values['project_image']) {
                    remove_uploaded_file($currentImage ?: null);
                }
                if ($currentAttachment['path'] !== $values['project_attachment_path']) {
                    remove_uploaded_file($currentAttachment['path']);
                }
                flash('success', 'Project updated.');
            } else {
                $statement = $pdo->prepare('INSERT INTO projects (project_title, project_description, project_category, technologies, project_image, project_url, project_attachment_path, project_attachment_name, project_attachment_mime, project_attachment_size) VALUES (:project_title, :project_description, :project_category, :technologies, :project_image, :project_url, :project_attachment_path, :project_attachment_name, :project_attachment_mime, :project_attachment_size)');
                $statement->execute($values);
                flash('success', 'Project added.');
            }
            header('Location: projects.php');
            exit;
        } catch (RuntimeException $exception) {
            remove_uploaded_file($newImage);
            remove_uploaded_file($newAttachment);
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            remove_uploaded_file($newImage);
            remove_uploaded_file($newAttachment);
            error_log('Project update failed: ' . $exception->getMessage());
            $error = 'Unable to save the project. Please try again.';
        }
    }
    $edit = $values + [
        'id' => $id,
        'project_image' => $currentImage,
        'project_attachment_path' => $currentAttachment['path'],
        'project_attachment_name' => $currentAttachment['name'],
        'project_attachment_size' => $currentAttachment['size'],
    ];
}
if (!$edit && isset($_GET['edit'])) {
    $statement = $pdo->prepare('SELECT * FROM projects WHERE id=:id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $edit = $statement->fetch() ?: null;
}
$projects = $pdo->query('SELECT * FROM projects ORDER BY created_at DESC')->fetchAll();

admin_header('Projects');
?>
<section class="page-heading"><p class="eyebrow">MADE WITH INTENTION</p><h1>Projects</h1><p>Collect your work and give each project the context it deserves.</p></section>
<?php if ($error): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
<section class="panel"><h2><?= $edit ? 'Edit project' : 'Add a project' ?></h2>
    <form class="admin-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= e((string) ($edit['id'] ?? '')) ?>">
        <div class="form-grid">
            <label>Project title<input name="project_title" value="<?= e($edit['project_title'] ?? '') ?>" required maxlength="180"></label>
            <label>Category<input name="project_category" value="<?= e($edit['project_category'] ?? '') ?>" required maxlength="100"></label>
            <label>Technologies<input name="technologies" value="<?= e($edit['technologies'] ?? '') ?>" placeholder="HTML, CSS, Figma" maxlength="255"></label>
            <label>Project URL<input type="url" name="project_url" value="<?= e($edit['project_url'] ?? '') ?>" placeholder="https://" maxlength="500"></label>
            <label class="full-width">Description<textarea name="project_description" rows="4" required><?= e($edit['project_description'] ?? '') ?></textarea></label>
            <label class="full-width">Project image <span class="field-hint">JPG, JPEG, PNG, GIF, or WEBP · up to <?= e(upload_limit_label()) ?></span><input type="file" name="project_image" accept=".jpg,.jpeg,.png,.gif,.webp" data-upload-input data-max-bytes="<?= PORTFOLIO_MAX_UPLOAD_BYTES ?>"><span class="upload-file-info" aria-live="polite"></span></label>
            <label class="full-width">Project attachment <span class="field-hint">Images, PDF, Word, text, spreadsheets, presentations, ZIP, RAR, 7Z, TAR, or GZ · up to <?= e(upload_limit_label()) ?></span><input type="file" name="project_attachment" accept=".jpg,.jpeg,.png,.gif,.webp,.svg,.pdf,.doc,.docx,.txt,.rtf,.xls,.xlsx,.csv,.ppt,.pptx,.md,.odt,.ods,.odp,.zip,.rar,.7z,.tar,.gz" data-upload-input data-max-bytes="<?= PORTFOLIO_MAX_UPLOAD_BYTES ?>"><span class="upload-file-info" aria-live="polite">Supported types: JPG, JPEG, PNG, GIF, WEBP, SVG, PDF, DOC, DOCX, TXT, RTF, XLS, XLSX, CSV, PPT, PPTX, MD, ODT, ODS, ODP, ZIP, RAR, 7Z, TAR, GZ.</span></label>
        </div>
        <?php $projectPreviewUrl = uploaded_file_url($edit['project_image'] ?? null, '..'); ?>
        <?php if ($projectPreviewUrl): ?><p class="current-image">Current image: <img src="<?= e($projectPreviewUrl) ?>" alt="Current project"></p><?php endif; ?>
        <?php if (!empty($edit['project_attachment_path'])): ?><p class="current-attachment">Current attachment: <a href="../download_project.php?id=<?= (int) $edit['id'] ?>"><?= e($edit['project_attachment_name']) ?></a> <span>(<?= e(format_file_size((int) $edit['project_attachment_size'])) ?>)</span></p><?php endif; ?>
        <button class="admin-button" type="submit">Save project <span>→</span></button><?php if ($edit): ?> <a class="cancel-link" href="projects.php">Cancel edit</a><?php endif; ?>
    </form>
    <?php if ($edit && !empty($edit['project_attachment_path'])): ?><form class="attachment-delete-form" method="post" onsubmit="return confirm('Remove this project attachment?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><input type="hidden" name="action" value="delete_attachment"><button class="delete-link" type="submit">Delete attachment</button></form><?php endif; ?>
</section>
<section class="panel table-panel"><h2>Published projects <span class="count-badge"><?= count($projects) ?></span></h2>
    <?php if ($projects): ?><div class="table-wrap"><table><thead><tr><th>Project</th><th>Category</th><th>Added</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($projects as $project): ?><tr><td><strong><?= e($project['project_title']) ?></strong></td><td><?= e($project['project_category']) ?></td><td><?= e(date('M Y', strtotime($project['created_at']))) ?></td><td class="table-actions"><a href="?edit=<?= (int) $project['id'] ?>">Edit</a><form method="post" onsubmit="return confirm('Delete this project?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int) $project['id'] ?>"><input type="hidden" name="action" value="delete"><button class="delete-link" type="submit">Delete</button></form></td></tr><?php endforeach; ?>
    </tbody></table></div><?php else: ?><p class="empty-note">No projects added yet.</p><?php endif; ?>
</section>
<?php admin_footer(); ?>
