<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$person = $pdo->query('SELECT * FROM personal_info ORDER BY id LIMIT 1')->fetch();
$values = $person ?: ['full_name' => '', 'professional_title' => '', 'about_me' => '', 'email' => '', 'phone' => '', 'address' => '', 'profile_image' => '', 'course' => '', 'section' => '', 'professional_interests' => ''];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $values = array_merge($values, [
        'full_name' => trim((string) ($_POST['full_name'] ?? '')),
        'professional_title' => trim((string) ($_POST['professional_title'] ?? '')),
        'about_me' => trim((string) ($_POST['about_me'] ?? '')),
        'email' => trim((string) ($_POST['email'] ?? '')),
        'phone' => trim((string) ($_POST['phone'] ?? '')),
        'address' => trim((string) ($_POST['address'] ?? '')),
        'course' => trim((string) ($_POST['course'] ?? '')),
        'section' => trim((string) ($_POST['section'] ?? '')),
        'professional_interests' => trim((string) ($_POST['professional_interests'] ?? '')),
    ]);

    if (
        $values['full_name'] === ''
        || mb_strlen($values['full_name']) > 150
        || $values['professional_title'] === ''
        || mb_strlen($values['professional_title']) > 180
        || mb_strlen($values['about_me']) > 10000
        || mb_strlen($values['professional_interests']) > 5000
        || ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL))
        || mb_strlen($values['email']) > 190
        || mb_strlen($values['phone']) > 50
        || mb_strlen($values['address']) > 255
        || mb_strlen($values['course']) > 180
        || mb_strlen($values['section']) > 80
    ) {
        $error = 'Check the name, title, biography, email format, and maximum field lengths.';
    } else {
        $oldImage = $values['profile_image'] ?: null;
        $uploadedImage = null;
        try {
            $uploadedImage = upload_image('profile_image', $oldImage);
            $parameters = [
                'full_name' => $values['full_name'],
                'professional_title' => $values['professional_title'],
                'about_me' => $values['about_me'],
                'email' => $values['email'],
                'phone' => $values['phone'],
                'address' => $values['address'],
                'profile_image' => $uploadedImage,
                'course' => $values['course'],
                'section' => $values['section'],
                'professional_interests' => $values['professional_interests'],
            ];
            if ($person) {
                $statement = $pdo->prepare('UPDATE personal_info SET full_name=:full_name, professional_title=:professional_title, about_me=:about_me, email=:email, phone=:phone, address=:address, profile_image=:profile_image, course=:course, section=:section, professional_interests=:professional_interests WHERE id=:id');
                $statement->execute($parameters + ['id' => $person['id']]);
            } else {
                $statement = $pdo->prepare('INSERT INTO personal_info (full_name, professional_title, about_me, email, phone, address, profile_image, course, section, professional_interests) VALUES (:full_name, :professional_title, :about_me, :email, :phone, :address, :profile_image, :course, :section, :professional_interests)');
                $statement->execute($parameters);
            }
            $values['profile_image'] = $uploadedImage;
            if ($oldImage !== $uploadedImage) {
                remove_uploaded_image($oldImage);
            }
            flash('success', 'Your profile has been updated.');
            header('Location: personal.php');
            exit;
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            if ($uploadedImage !== $oldImage) {
                remove_uploaded_image($uploadedImage);
            }
            error_log('Profile update failed: ' . $exception->getMessage());
            $error = 'Unable to save your profile. Please try again.';
        }
    }
}

admin_header('Personal profile');
?>
<section class="page-heading"><p class="eyebrow">THE PERSON BEHIND THE WORK</p><h1>Personal profile</h1><p>Shape the introduction and contact details visitors see first.</p></section>
<?php if ($error): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
<form class="panel admin-form" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <div class="form-grid">
        <label>Full name<input name="full_name" value="<?= e($values['full_name']) ?>" required maxlength="150"></label>
        <label>Professional title<input name="professional_title" value="<?= e($values['professional_title']) ?>" required maxlength="180"></label>
        <label>Email address<input type="email" name="email" value="<?= e($values['email']) ?>" maxlength="190"></label>
        <label>Phone<input name="phone" value="<?= e($values['phone']) ?>" maxlength="50"></label>
        <label>Address<input name="address" value="<?= e($values['address']) ?>" maxlength="255"></label>
        <label>Course / program<input name="course" value="<?= e($values['course']) ?>" maxlength="180"></label>
        <label>Section<input name="section" value="<?= e($values['section'] ?? '') ?>" maxlength="80"></label>
        <label class="full-width">About me<textarea name="about_me" rows="7" maxlength="10000"><?= e($values['about_me']) ?></textarea></label>
        <label class="full-width">Professional interests <span class="field-hint">Optional; leave blank until you want to share them</span><textarea name="professional_interests" rows="4" maxlength="5000"><?= e($values['professional_interests'] ?? '') ?></textarea></label>
        <label class="full-width">Profile image <span class="field-hint">JPG, JPEG, PNG, GIF, or WEBP · up to <?= e(upload_limit_label()) ?></span><input type="file" name="profile_image" accept=".jpg,.jpeg,.png,.gif,.webp" data-upload-input data-max-bytes="<?= PORTFOLIO_MAX_UPLOAD_BYTES ?>"><span class="upload-file-info" aria-live="polite"></span></label>
    </div>
    <?php $profilePreviewUrl = uploaded_file_url($values['profile_image'] ?: null, '..'); ?>
    <?php if ($profilePreviewUrl): ?><p class="current-image">Current image: <img src="<?= e($profilePreviewUrl) ?>" alt="Current profile"></p><?php endif; ?>
    <button class="admin-button" type="submit">Save profile <span>→</span></button>
</form>
<?php admin_footer(); ?>
