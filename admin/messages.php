<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $type = $_POST['record_type'] ?? '';
    $action = $_POST['action'] ?? '';
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $error = '';

    if (!is_string($type) || !is_string($action) || $id === false) {
        $error = 'Choose a valid message or comment action.';
    } else {
        try {
            if ($type === 'message' && in_array($action, ['read', 'unread', 'delete'], true)) {
                $exists = $pdo->prepare('SELECT id FROM contact_messages WHERE id = :id');
                $exists->execute(['id' => $id]);
                if (!$exists->fetchColumn()) {
                    $error = 'That message could not be found.';
                } elseif ($action === 'delete') {
                    $statement = $pdo->prepare('DELETE FROM contact_messages WHERE id = :id');
                    $statement->execute(['id' => $id]);
                } else {
                    $statement = $pdo->prepare('UPDATE contact_messages SET status = :status WHERE id = :id');
                    $statement->execute(['status' => $action, 'id' => $id]);
                }
            } elseif ($type === 'comment' && in_array($action, ['approve', 'reject', 'delete'], true)) {
                $exists = $pdo->prepare('SELECT id FROM portfolio_comments WHERE id = :id');
                $exists->execute(['id' => $id]);
                if (!$exists->fetchColumn()) {
                    $error = 'That comment could not be found.';
                } elseif ($action === 'delete') {
                    $statement = $pdo->prepare('DELETE FROM portfolio_comments WHERE id = :id');
                    $statement->execute(['id' => $id]);
                } else {
                    $statement = $pdo->prepare('UPDATE portfolio_comments SET status = :status WHERE id = :id');
                    $statement->execute(['status' => $action === 'approve' ? 'approved' : 'rejected', 'id' => $id]);
                }
            } else {
                $error = 'Choose a valid message or comment action.';
            }
        } catch (PDOException $exception) {
            error_log('Admin message/comment action failed: ' . $exception->getMessage());
            $error = 'The action could not be completed. Please try again.';
        }
    }

    if ($error !== '') {
        flash('error', $error);
    } else {
        flash('success', 'The selected item has been updated.');
    }
    header('Location: messages.php');
    exit;
}

$messageCounts = $pdo->query(
    "SELECT COUNT(*) AS total, COALESCE(SUM(status = 'unread'), 0) AS unread FROM contact_messages"
)->fetch();
$commentCounts = $pdo->query(
    "SELECT COUNT(*) AS total, COALESCE(SUM(status = 'pending'), 0) AS pending, COALESCE(SUM(status = 'approved'), 0) AS approved FROM portfolio_comments"
)->fetch();
$messages = $pdo->query('SELECT id, full_name, email, subject, message, status, created_at FROM contact_messages ORDER BY created_at DESC, id DESC')->fetchAll();
$comments = $pdo->query('SELECT id, visitor_name, email, `comment`, status, created_at FROM portfolio_comments ORDER BY created_at DESC, id DESC')->fetchAll();

admin_header('Messages & Comments');
?>
<section class="page-heading">
    <p class="eyebrow">VISITOR CONVERSATIONS</p>
    <h1>Messages &amp; Comments</h1>
    <p>Review private messages and moderate visitor feedback before it appears publicly.</p>
</section>
<section class="stat-grid management-stats" aria-label="Message and comment totals">
    <article class="stat-card"><span>Total messages</span><strong><?= (int) $messageCounts['total'] ?></strong><small>Private contact submissions</small></article>
    <article class="stat-card"><span>Unread messages</span><strong><?= (int) $messageCounts['unread'] ?></strong><small>Awaiting your review</small></article>
    <article class="stat-card"><span>Pending comments</span><strong><?= (int) $commentCounts['pending'] ?></strong><small>Not shown publicly</small></article>
    <article class="stat-card"><span>Approved comments</span><strong><?= (int) $commentCounts['approved'] ?></strong><small>Visible on the portfolio</small></article>
</section>

<section class="panel management-panel" id="incoming-messages">
    <div class="panel-heading"><div><p class="eyebrow">PRIVATE INBOX</p><h2>Incoming messages <span class="count-badge"><?= (int) $messageCounts['total'] ?></span></h2></div></div>
    <?php if ($messages): ?>
        <div class="management-list">
            <?php foreach ($messages as $message): ?>
                <article class="management-item<?= $message['status'] === 'unread' ? ' is-unread' : '' ?>">
                    <div class="management-item-heading">
                        <div><h3><?= e($message['full_name']) ?></h3><a href="mailto:<?= e($message['email']) ?>"><?= e($message['email']) ?></a></div>
                        <div class="management-item-meta"><span class="status-badge status-<?= e($message['status']) ?>"><?= e(ucfirst($message['status'])) ?></span><time datetime="<?= e(date(DATE_ATOM, strtotime($message['created_at']))) ?>"><?= e(date('M j, Y · g:i a', strtotime($message['created_at']))) ?></time></div>
                    </div>
                    <h4><?= e($message['subject']) ?></h4>
                    <p class="management-message"><?= nl2br(e($message['message'])) ?></p>
                    <div class="management-actions">
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="record_type" value="message">
                            <input type="hidden" name="id" value="<?= (int) $message['id'] ?>">
                            <input type="hidden" name="action" value="<?= $message['status'] === 'unread' ? 'read' : 'unread' ?>">
                            <button class="management-button" type="submit">Mark <?= $message['status'] === 'unread' ? 'Read' : 'Unread' ?></button>
                        </form>
                        <form method="post" onsubmit="return confirm('Delete this message permanently?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="record_type" value="message">
                            <input type="hidden" name="id" value="<?= (int) $message['id'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <button class="management-button management-delete" type="submit">Delete</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?><p class="empty-note">There are no messages yet.</p><?php endif; ?>
</section>

<section class="panel management-panel" id="visitor-comments">
    <div class="panel-heading"><div><p class="eyebrow">MODERATION QUEUE</p><h2>Visitor comments <span class="count-badge"><?= (int) $commentCounts['total'] ?></span></h2></div></div>
    <?php if ($comments): ?>
        <div class="management-list">
            <?php foreach ($comments as $comment): ?>
                <article class="management-item">
                    <div class="management-item-heading">
                        <div><h3><?= e($comment['visitor_name']) ?></h3><?php if ($comment['email'] !== null && $comment['email'] !== ''): ?><a href="mailto:<?= e($comment['email']) ?>"><?= e($comment['email']) ?></a><?php else: ?><span class="management-muted">Email not provided</span><?php endif; ?></div>
                        <div class="management-item-meta"><span class="status-badge status-<?= e($comment['status']) ?>"><?= e(ucfirst($comment['status'])) ?></span><time datetime="<?= e(date(DATE_ATOM, strtotime($comment['created_at']))) ?>"><?= e(date('M j, Y · g:i a', strtotime($comment['created_at']))) ?></time></div>
                    </div>
                    <p class="management-message"><?= nl2br(e($comment['comment'])) ?></p>
                    <div class="management-actions">
                        <?php if ($comment['status'] !== 'approved'): ?>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="record_type" value="comment">
                                <input type="hidden" name="id" value="<?= (int) $comment['id'] ?>">
                                <input type="hidden" name="action" value="approve">
                                <button class="management-button" type="submit">Approve</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($comment['status'] !== 'rejected'): ?>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="record_type" value="comment">
                                <input type="hidden" name="id" value="<?= (int) $comment['id'] ?>">
                                <input type="hidden" name="action" value="reject">
                                <button class="management-button" type="submit">Reject</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" onsubmit="return confirm('Delete this comment permanently?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="record_type" value="comment">
                            <input type="hidden" name="id" value="<?= (int) $comment['id'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <button class="management-button management-delete" type="submit">Delete</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?><p class="empty-note">There are no visitor comments yet.</p><?php endif; ?>
</section>
<?php admin_footer(); ?>
