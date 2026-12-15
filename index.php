<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$contactDefaults = ['full_name' => '', 'email' => '', 'subject' => '', 'message' => ''];
$commentDefaults = ['visitor_name' => '', 'email' => '', 'comment' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $form = $_POST['form_type'] ?? '';
    if (!is_string($form) || !in_array($form, ['contact', 'comment'], true)) {
        http_response_code(400);
        exit('Invalid form submission.');
    }

    $token = $_POST['form_token'] ?? '';
    $expectedToken = $_SESSION['public_form_tokens'][$form] ?? '';
    if (!is_string($token) || !is_string($expectedToken) || $expectedToken === '' || !hash_equals($expectedToken, $token)) {
        $_SESSION['public_notice'] = ['type' => 'error', 'message' => 'This form was already submitted or has expired. Please refresh and try again.', 'form' => $form];
        header('Location: index.php#' . ($form === 'contact' ? 'contact-form' : 'comments'));
        exit;
    }

    if (!empty($_POST['website'])) {
        unset($_SESSION['public_form_tokens'][$form]);
        $_SESSION['public_notice'] = [
            'type' => 'success',
            'message' => $form === 'contact' ? 'Thank you. Your message has been received.' : 'Thank you. Your feedback has been submitted for review.',
            'form' => $form,
        ];
        header('Location: index.php#' . ($form === 'contact' ? 'contact-form' : 'comments'));
        exit;
    }

    $values = [];
    if ($form === 'contact') {
        foreach (array_keys($contactDefaults) as $field) {
            $posted = $_POST[$field] ?? '';
            $values[$field] = is_string($posted) ? trim(strip_tags($posted)) : '';
        }
        $values['full_name'] = preg_replace('/[\x00-\x1F\x7F]/', '', $values['full_name']) ?? '';
        $values['subject'] = preg_replace('/[\x00-\x1F\x7F]/', '', $values['subject']) ?? '';
        $values['message'] = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', str_replace(["\r\n", "\r"], "\n", $values['message'])) ?? '';
        $errors = [];
        if ($values['full_name'] === '' || mb_strlen($values['full_name']) > 150) {
            $errors[] = 'Enter your name (up to 150 characters).';
        }
        if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 190) {
            $errors[] = 'Enter a valid email address.';
        }
        if ($values['subject'] === '' || mb_strlen($values['subject']) > 180) {
            $errors[] = 'Enter a subject (up to 180 characters).';
        }
        if ($values['message'] === '' || mb_strlen($values['message']) > 10000) {
            $errors[] = 'Enter a message (up to 10,000 characters).';
        }
        $anchor = 'contact-form';
        $rateLimit = 3;
    } else {
        foreach (array_keys($commentDefaults) as $field) {
            $posted = $_POST[$field] ?? '';
            $values[$field] = is_string($posted) ? trim(strip_tags($posted)) : '';
        }
        $values['visitor_name'] = preg_replace('/[\x00-\x1F\x7F]/', '', $values['visitor_name']) ?? '';
        $values['comment'] = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', str_replace(["\r\n", "\r"], "\n", $values['comment'])) ?? '';
        $errors = [];
        if ($values['visitor_name'] === '' || mb_strlen($values['visitor_name']) > 120) {
            $errors[] = 'Enter your name (up to 120 characters).';
        }
        if ($values['email'] !== '' && (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 190)) {
            $errors[] = 'Enter a valid email address or leave it blank.';
        }
        if ($values['comment'] === '' || mb_strlen($values['comment']) > 5000) {
            $errors[] = 'Enter feedback (up to 5,000 characters).';
        }
        $anchor = 'comments';
        $rateLimit = 4;
    }

    if ($errors) {
        $_SESSION['public_form_values'][$form] = $values;
        $_SESSION['public_notice'] = ['type' => 'error', 'message' => implode(' ', $errors), 'form' => $form];
        header('Location: index.php#' . $anchor);
        exit;
    }

    if (!allow_public_submission($form, $rateLimit, 600)) {
        $_SESSION['public_form_values'][$form] = $values;
        $_SESSION['public_notice'] = ['type' => 'error', 'message' => 'Please wait a few minutes before submitting again.', 'form' => $form];
        header('Location: index.php#' . $anchor);
        exit;
    }

    try {
        if ($form === 'contact') {
            $statement = $pdo->prepare(
                'INSERT INTO contact_messages (full_name, email, subject, message, status) VALUES (:full_name, :email, :subject, :message, \'unread\')'
            );
            $statement->execute([
                'full_name' => $values['full_name'],
                'email' => $values['email'],
                'subject' => $values['subject'],
                'message' => $values['message'],
            ]);
            $successMessage = 'Thank you. Your message has been sent successfully.';
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO portfolio_comments (visitor_name, email, `comment`, status) VALUES (:visitor_name, :email, :comment, \'pending\')'
            );
            $statement->execute([
                'visitor_name' => $values['visitor_name'],
                'email' => $values['email'] !== '' ? $values['email'] : null,
                'comment' => $values['comment'],
            ]);
            $successMessage = 'Thank you. Your feedback has been submitted for administrator review.';
        }

        unset($_SESSION['public_form_tokens'][$form], $_SESSION['public_form_values'][$form]);
        $_SESSION['public_notice'] = ['type' => 'success', 'message' => $successMessage, 'form' => $form];
    } catch (PDOException $exception) {
        error_log(ucfirst($form) . ' submission failed: ' . $exception->getMessage());
        $_SESSION['public_form_values'][$form] = $values;
        $_SESSION['public_notice'] = ['type' => 'error', 'message' => 'We could not submit your request right now. Please try again later.', 'form' => $form];
    }

    header('Location: index.php#' . $anchor);
    exit;
}

$contactValues = $_SESSION['public_form_values']['contact'] ?? $contactDefaults;
$commentValues = $_SESSION['public_form_values']['comment'] ?? $commentDefaults;
unset($_SESSION['public_form_values']['contact'], $_SESSION['public_form_values']['comment']);
$publicNotice = $_SESSION['public_notice'] ?? null;
unset($_SESSION['public_notice']);
if ($publicNotice === null) {
    $existingNotice = take_flash();
    if ($existingNotice) {
        $publicNotice = ['type' => $existingNotice['type'], 'message' => $existingNotice['message'], 'form' => 'contact'];
    }
}
foreach (['contact', 'comment'] as $form) {
    if (empty($_SESSION['public_form_tokens'][$form])) {
        $_SESSION['public_form_tokens'][$form] = bin2hex(random_bytes(32));
    }
}

$person = $pdo->query('SELECT * FROM personal_info ORDER BY id LIMIT 1')->fetch() ?: [
    'full_name' => '',
    'professional_title' => '',
    'about_me' => '',
    'email' => '',
    'phone' => '',
    'address' => '',
    'profile_image' => '',
    'course' => '',
    'section' => '',
    'professional_interests' => '',
];
$skills = $pdo->query('SELECT * FROM skills ORDER BY category, skill_name')->fetchAll();
$projects = $pdo->query('SELECT * FROM projects ORDER BY created_at DESC')->fetchAll();
$experience = $pdo->query('SELECT * FROM experience ORDER BY start_date DESC')->fetchAll();
$commentsUnavailable = false;
try {
    $approvedComments = $pdo->query(
        "SELECT visitor_name, `comment`, created_at FROM portfolio_comments WHERE status = 'approved' ORDER BY created_at DESC LIMIT 30"
    )->fetchAll();
} catch (PDOException $exception) {
    error_log('Unable to load approved portfolio comments: ' . $exception->getMessage());
    $approvedComments = [];
    $commentsUnavailable = true;
}
$firstName = explode(' ', trim($person['full_name']))[0] ?: 'Portfolio';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= e(mb_substr($person['about_me'], 0, 155)) ?>">
    <title><?= e($person['full_name'] ?: 'Personal Portfolio') ?> — Personal Portfolio</title>
    <?php theme_bootstrap_script(); ?>
    <link rel="stylesheet" href="assets/css/style.css?v=20261214-3">
</head>
<body>
<header class="site-header">
    <?php logo_pull_cord('public'); ?>
    <button class="menu-toggle" aria-controls="main-navigation" aria-label="Toggle navigation" aria-expanded="false">Menu <span>☰</span></button>
    <nav class="main-nav" id="main-navigation" aria-label="Main navigation">
        <a href="#home">Home</a><a href="#about">About</a><a href="#skills">Skills</a>
        <a href="#experience">Experience</a><a href="#projects">Projects</a><a href="#contact">Contact</a>
    </nav>
    <div class="header-actions">
        <a class="header-note" href="#contact">Available for opportunities <span>↗</span></a>
        <?php theme_switch(); ?>
    </div>
</header>

<main>
    <section class="hero section-wrap" id="home">
        <div class="hero-copy" data-reveal="fade-up">
            <p class="eyebrow"><span class="eyebrow-line"></span> PORTFOLIO · <?= date('Y') ?></p>
            <h1><?= e($person['full_name'] ?: 'Portfolio profile coming soon') ?><?php if ($person['full_name']): ?><span class="period">.</span><?php endif; ?></h1>
            <?php if ($person['professional_title']): ?><p class="hero-title"><?= e($person['professional_title']) ?></p><?php endif; ?>
            <p class="hero-intro"><?= e(mb_substr($person['about_me'] ?: 'A portfolio of study, projects, and work in progress.', 0, 220)) ?></p>
            <div class="hero-actions">
                <a class="button button-dark" href="#projects">Explore my projects <span>↘</span></a>
                <a class="text-link" href="#contact">Contact me <span>↗</span></a>
            </div>
            <div class="hero-index"><span>01</span> — A collection of work, thought & practice</div>
        </div>
        <div class="hero-art" data-reveal="scale-in">
            <div class="image-frame">
                <?php if (!empty($person['profile_image'])): ?>
                    <?php $profileImageUrl = uploaded_file_url($person['profile_image']); ?>
                    <?php if ($profileImageUrl): ?><img src="<?= e($profileImageUrl) ?>" alt="<?= e($person['full_name']) ?>">
                    <?php else: ?><div class="portrait-placeholder"><span><?= e(strtoupper(substr($firstName, 0, 1))) ?></span></div><?php endif; ?>
                <?php else: ?>
                    <div class="portrait-placeholder"><span><?= e(strtoupper(substr($firstName, 0, 1))) ?></span></div>
                <?php endif; ?>
            </div>
            <span class="image-caption">A little about me <span>✳</span></span>
            <span class="art-number">FIG. 01</span>
        </div>
        <a class="scroll-cue" href="#about">SCROLL TO EXPLORE <span>↓</span></a>
    </section>

    <section class="about section-wrap section-lined" id="about">
        <div class="section-heading" data-reveal="fade-in-left"><span class="section-number">01 /</span><h2>A considered<br><em>introduction.</em></h2></div>
        <div class="about-content" data-reveal="fade-in-right">
            <p class="lead-copy"><?= $person['about_me'] !== '' ? nl2br(e($person['about_me'])) : 'A personal introduction has not been added yet.' ?></p>
            <div class="about-details">
                <div><span class="detail-label">Currently studying</span><p><?= e($person['course'] ?: '—') ?></p></div>
                <div><span class="detail-label">Section</span><p><?= e($person['section'] ?: '—') ?></p></div>
                <?php if (!empty($person['professional_interests'])): ?><div class="interests-detail"><span class="detail-label">Professional interests</span><p><?= nl2br(e($person['professional_interests'])) ?></p></div><?php endif; ?>
                <?php if (!empty($person['email'])): ?><div><span class="detail-label">Email</span><p><a href="mailto:<?= e($person['email']) ?>"><?= e($person['email']) ?></a></p></div><?php endif; ?>
                <?php if (!empty($person['phone'])): ?><div><span class="detail-label">Phone</span><p><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $person['phone'])) ?>"><?= e($person['phone']) ?></a></p></div><?php endif; ?>
                <?php if (!empty($person['address'])): ?><div><span class="detail-label">Address</span><p><?= e($person['address']) ?></p></div><?php endif; ?>
            </div>
        </div>
    </section>

    <section class="skills section-wrap section-lined" id="skills">
        <div class="section-heading" data-reveal="fade-in-left"><span class="section-number">02 /</span><h2>Things I do<br><em>well.</em></h2></div>
        <div class="skills-content" data-reveal="fade-in-right">
            <p class="section-intro">A growing toolkit shaped by curiosity, practice, and collaboration.</p>
            <?php if ($skills): ?>
                <div class="skill-list">
                    <?php foreach ($skills as $skill): ?>
                        <article class="skill-row" data-reveal="fade-up">
                            <div class="skill-title"><h3><?= e($skill['skill_name']) ?></h3><span><?= e($skill['category']) ?></span></div>
                            <div class="skill-meter" role="img" aria-label="<?= (int) $skill['proficiency'] ?> percent proficiency"><span style="width: <?= (int) $skill['proficiency'] ?>%"></span></div>
                            <span class="skill-percent"><?= (int) $skill['proficiency'] ?>%</span>
                            <?php if ($skill['description']): ?><p class="skill-description"><?= e($skill['description']) ?></p><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?><p class="empty-note">Skills will appear here soon.</p><?php endif; ?>
        </div>
    </section>

    <section class="experience section-wrap section-lined" id="experience">
        <div class="section-heading" data-reveal="fade-in-left"><span class="section-number">03 /</span><h2>Where I've<br><em>been.</em></h2></div>
        <div class="experience-content" data-reveal="fade-in-right">
            <?php if ($experience): ?>
                <?php foreach ($experience as $item): ?>
                    <article class="experience-row" data-reveal="fade-up">
                        <p class="experience-date"><?= e(date('Y', strtotime($item['start_date']))) ?> — <?= $item['end_date'] ? e(date('Y', strtotime($item['end_date']))) : 'Present' ?></p>
                        <div><h3><?= e($item['title']) ?></h3><p class="organization"><?= e($item['organization']) ?></p><p><?= nl2br(e($item['description'] ?? '')) ?></p></div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?><p class="empty-note">Education and experience will appear here soon.</p><?php endif; ?>
        </div>
    </section>

    <section class="projects section-wrap section-lined" id="projects">
        <div class="projects-heading">
            <div class="section-heading" data-reveal="fade-in-left"><span class="section-number">04 /</span><h2>Selected<br><em>work.</em></h2></div>
            <p class="section-intro">A selection of ideas made tangible. Each one a small lesson in making things with care.</p>
        </div>
        <?php if ($projects): ?>
            <div class="project-grid">
                <?php foreach ($projects as $index => $project): ?>
                    <article class="project-card" data-reveal="scale-in">
                        <a class="project-image" href="<?= $project['project_url'] ? e($project['project_url']) : '#contact' ?>" <?= $project['project_url'] ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <?php $projectImageUrl = uploaded_file_url($project['project_image']); ?>
                            <?php if ($projectImageUrl): ?><img src="<?= e($projectImageUrl) ?>" alt="<?= e($project['project_title']) ?>" loading="lazy">
                            <?php else: ?><div class="project-placeholder placeholder-<?= ($index % 3) + 1 ?>"><span>PROJECT<br><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></span></div><?php endif; ?>
                            <span class="project-arrow">↗</span>
                        </a>
                        <div class="project-meta"><span><?= e($project['project_category']) ?></span><span><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></span></div>
                        <h3><?= e($project['project_title']) ?></h3>
                        <p><?= e($project['project_description']) ?></p>
                        <?php if ($project['technologies']): ?><span class="project-tech"><?= e($project['technologies']) ?></span><?php endif; ?>
                        <?php if (!empty($project['project_attachment_path'])): ?><a class="project-download" href="download_project.php?id=<?= (int) $project['id'] ?>">Download project file <span aria-hidden="true">↓</span></a><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?><p class="empty-note">Projects will appear here soon.</p><?php endif; ?>
    </section>

    <section class="contact section-wrap" id="contact">
        <p class="eyebrow" data-reveal="fade-in"><span class="eyebrow-line"></span> THE NEXT CHAPTER</p>
        <div class="contact-row" data-reveal="fade-up"><h2>Get in<br><em>touch.</em></h2>
            <a class="contact-stamp" href="#contact-form">LET'S TALK <span>↘</span></a>
        </div>
        <div class="contact-details" data-reveal="fade-in">
            <?php if (!empty($person['email'])): ?><a href="mailto:<?= e($person['email']) ?>"><?= e($person['email']) ?></a><?php endif; ?>
            <?php if (!empty($person['phone'])): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $person['phone'])) ?>"><?= e($person['phone']) ?></a><?php endif; ?>
            <?php if (!empty($person['address'])): ?><span><?= e($person['address']) ?></span><?php endif; ?>
            <?php if (empty($person['email']) && empty($person['phone']) && empty($person['address'])): ?><p class="contact-copy">Contact details have not been added.</p><?php endif; ?>
        </div>
        <div class="public-form-wrap" id="contact-form" data-reveal="fade-up">
            <div class="public-form-heading"><p class="eyebrow">SEND A NOTE</p><h3>Start a conversation.</h3><p>Your message goes directly to the portfolio administrator.</p></div>
            <?php if ($publicNotice && $publicNotice['form'] === 'contact'): ?><div class="public-notice public-notice-<?= e($publicNotice['type']) ?>" role="<?= $publicNotice['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($publicNotice['message']) ?></div><?php endif; ?>
            <form class="public-form contact-form" method="post" action="index.php#contact-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="form_token" value="<?= e($_SESSION['public_form_tokens']['contact']) ?>">
                <input type="hidden" name="form_type" value="contact">
                <div class="honeypot" aria-hidden="true"><label for="contact-website">Leave this field empty</label><input id="contact-website" type="text" name="website" tabindex="-1" autocomplete="off"></div>
                <label>Full Name<input name="full_name" autocomplete="name" required maxlength="150" value="<?= e($contactValues['full_name']) ?>"></label>
                <label>Email Address<input type="email" name="email" autocomplete="email" required maxlength="190" value="<?= e($contactValues['email']) ?>"></label>
                <label class="form-wide">Subject<input name="subject" required maxlength="180" value="<?= e($contactValues['subject']) ?>"></label>
                <label class="form-wide">Message<textarea name="message" rows="6" required maxlength="10000"><?= e($contactValues['message']) ?></textarea></label>
                <button class="contact-submit" type="submit">Send Message <span aria-hidden="true">↗</span></button>
            </form>
        </div>
    </section>

    <section class="comments section-wrap section-lined" id="comments">
        <div class="section-heading" data-reveal="fade-in-left"><span class="section-number">05 /</span><h2>A shared<br><em>reflection.</em></h2></div>
        <div class="comments-content" data-reveal="fade-in-right">
            <p class="section-intro">Have a thought about the portfolio? Leave a note. Feedback is reviewed before it appears here.</p>
            <?php if ($publicNotice && $publicNotice['form'] === 'comment'): ?><div class="public-notice public-notice-<?= e($publicNotice['type']) ?>" role="<?= $publicNotice['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($publicNotice['message']) ?></div><?php endif; ?>
            <form class="public-form comment-form" method="post" action="index.php#comments">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="form_token" value="<?= e($_SESSION['public_form_tokens']['comment']) ?>">
                <input type="hidden" name="form_type" value="comment">
                <div class="honeypot" aria-hidden="true"><label for="comment-website">Leave this field empty</label><input id="comment-website" type="text" name="website" tabindex="-1" autocomplete="off"></div>
                <label>Visitor Name<input name="visitor_name" autocomplete="name" required maxlength="120" value="<?= e($commentValues['visitor_name']) ?>"></label>
                <label>Email Address <span class="optional-label">(optional)</span><input type="email" name="email" autocomplete="email" maxlength="190" value="<?= e($commentValues['email']) ?>"></label>
                <label class="form-wide">Comment / Feedback<textarea name="comment" rows="5" required maxlength="5000"><?= e($commentValues['comment']) ?></textarea></label>
                <button class="contact-submit" type="submit">Submit Feedback <span aria-hidden="true">↗</span></button>
            </form>
            <div class="approved-comments" aria-live="polite">
                <h3>Visitor notes</h3>
                <?php if ($commentsUnavailable): ?><p class="empty-note">Visitor notes are temporarily unavailable.</p>
                <?php elseif ($approvedComments): ?>
                    <?php foreach ($approvedComments as $comment): ?><article class="comment-card" data-reveal="scale-in">
                        <div class="comment-meta"><strong><?= e($comment['visitor_name']) ?></strong><time datetime="<?= e(date(DATE_ATOM, strtotime($comment['created_at']))) ?>"><?= e(date('M j, Y', strtotime($comment['created_at']))) ?></time></div>
                        <p><?= nl2br(e($comment['comment'])) ?></p>
                    </article><?php endforeach; ?>
                <?php else: ?><p class="empty-note">No approved notes yet. Be the first to share feedback.</p><?php endif; ?>
            </div>
        </div>
    </section>
</main>
<footer class="site-footer" data-reveal="fade-in">
    <a class="wordmark" href="#home" aria-label="Back to home"><?= e(strtoupper(substr($firstName, 0, 1))) ?><span>.</span></a>
    <div class="footer-identity"><strong><?= e($person['full_name']) ?></strong><span><?= e($person['course'] ?: '') ?><?= !empty($person['section']) ? ' · ' . e($person['section']) : '' ?></span></div>
    <nav class="footer-nav" aria-label="Footer navigation"><a href="#about">About</a><a href="#projects">Projects</a><a href="#contact">Contact</a></nav>
    <span>© <?= date('Y') ?> <?= e($person['full_name']) ?></span>
    <a href="#home">Back to top ↑</a>
</footer>
<script src="assets/js/main.js?v=20261214-1"></script>
<script src="assets/js/ui.js?v=20261208-3"></script>
</body>
</html>
