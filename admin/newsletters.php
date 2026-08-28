<?php
/**
 * admin/newsletters.php
 * Admin Newsletter Management & Broadcast Service
 *
 * Features:
 * - Create, Edit, Delete Draft Newsletters
 * - Upload & Replace Newsletter Images (MIME validated, max 5MB)
 * - Live HTML Email Preview
 * - Send Newsletter Broadcast to All Subscribed Users via Symfony Mailer
 * - History Ledger with Delivery Status & Sent Timestamps
 */

require_once __DIR__ . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/uploader.php';

$page_title    = 'Newsletter Management';
$page_subtitle = 'Create, preview, and broadcast branded newsletters to your email subscribers';

$action = $_GET['action'] ?? 'list';
$id     = (int)($_GET['id'] ?? 0);
$msg    = '';
$err    = '';

// ── HANDLE FORM ACTIONS ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_admin_csrf($csrf)) {
        $err = 'Invalid or expired security token. Please try again.';
    } else {
        $sub_action = $_POST['sub_action'] ?? '';

        // 1. SAVE DRAFT OR CREATE
        if ($sub_action === 'create' || $sub_action === 'edit') {
            $subject        = trim($_POST['subject'] ?? '');
            $title          = trim($_POST['title'] ?? '');
            $content        = trim($_POST['content'] ?? '');
            $image_fallback = trim($_POST['existing_image'] ?? '');

            // Handle optional newsletter image upload
            $uploadRes = handle_image_upload('newsletter_image', 'news_', $image_fallback);
            if (!$uploadRes['success']) {
                $err = $uploadRes['error'];
            } else {
                $image_path = $uploadRes['filename'] !== 'images.jpg' ? $uploadRes['filename'] : $image_fallback;
            }

            if (!$err && ($subject === '' || $title === '' || $content === '')) {
                $err = 'Subject, Headline Title, and Message Content are required.';
            } elseif (!$err) {
                if ($sub_action === 'create') {
                    $stmt = $pdo->prepare('
                        INSERT INTO newsletters (subject, title, content, image_path, status)
                        VALUES (:subj, :title, :content, :img, "draft")
                    ');
                    $stmt->execute([
                        'subj'    => $subject,
                        'title'   => $title,
                        'content' => $content,
                        'img'     => $image_path ?: null,
                    ]);
                    header('Location: newsletters.php?msg=' . urlencode('Newsletter draft created successfully!'));
                    exit;
                } else {
                    $edit_id = (int)$_POST['edit_id'];
                    $stmt = $pdo->prepare('
                        UPDATE newsletters 
                        SET subject = :subj, title = :title, content = :content, image_path = :img
                        WHERE id = :id AND status = "draft"
                    ');
                    $stmt->execute([
                        'subj'    => $subject,
                        'title'   => $title,
                        'content' => $content,
                        'img'     => $image_path ?: null,
                        'id'      => $edit_id,
                    ]);
                    header('Location: newsletters.php?msg=' . urlencode('Newsletter draft updated successfully!'));
                    exit;
                }
            }
        }

        // 2. SEND NEWSLETTER BROADCAST TO SUBSCRIBERS
        elseif ($sub_action === 'send') {
            $send_id = (int)$_POST['send_id'];
            $stmt = $pdo->prepare('SELECT * FROM newsletters WHERE id = :id');
            $stmt->execute(['id' => $send_id]);
            $newsletter = $stmt->fetch();

            if (!$newsletter) {
                $err = 'Newsletter not found.';
            } else {
                // Fetch all subscribers
                $subStmt = $pdo->query('SELECT email FROM newsletter_subscribers ORDER BY id ASC');
                $subscribers = $subStmt->fetchAll(PDO::FETCH_COLUMN);

                if (empty($subscribers)) {
                    $err = 'No active subscribers found in the newsletter_subscribers table.';
                } else {
                    // Send broadcast via Symfony Mailer
                    $broadcastResult = sendNewsletterBroadcast(
                        $newsletter['subject'],
                        $newsletter['title'],
                        $newsletter['content'],
                        $newsletter['image_path'],
                        $subscribers
                    );

                    $sentCount = $broadcastResult['sent_count'];
                    $failCount = $broadcastResult['failed_count'];

                    // Update newsletter record
                    $upd = $pdo->prepare('
                        UPDATE newsletters 
                        SET status = "sent", recipient_count = :count, sent_at = NOW()
                        WHERE id = :id
                    ');
                    $upd->execute([
                        'count' => $sentCount,
                        'id'    => $send_id,
                    ]);

                    if ($sentCount > 0) {
                        $successText = "Newsletter \"{$newsletter['title']}\" broadcasted successfully to {$sentCount} subscriber(s)!";
                        if ($failCount > 0) {
                            $successText .= " ({$failCount} delivery failures logged).";
                        }
                        header('Location: newsletters.php?msg=' . urlencode($successText));
                        exit;
                    } else {
                        $err = "Failed to dispatch emails via SMTP. " . (!empty($broadcastResult['errors']) ? implode(', ', array_slice($broadcastResult['errors'], 0, 2)) : 'Check mail_error.log.');
                    }
                }
            }
        }

        // 3. DELETE DRAFT
        elseif ($sub_action === 'delete') {
            $del_id = (int)$_POST['delete_id'];
            $stmt = $pdo->prepare('DELETE FROM newsletters WHERE id = :id');
            $stmt->execute(['id' => $del_id]);
            header('Location: newsletters.php?msg=' . urlencode('Newsletter removed successfully!'));
            exit;
        }
    }
}

if (isset($_GET['msg'])) $msg = $_GET['msg'];

// ── FETCH NEWSLETTER FOR EDITING / PREVIEW ──
$editNewsletter = null;
if (($action === 'edit' || $action === 'preview') && $id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM newsletters WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $editNewsletter = $stmt->fetch();
    if (!$editNewsletter) {
        header('Location: newsletters.php');
        exit;
    }
}

// ── FETCH SUBSCRIBER STATS & NEWSLETTERS LIST ──
$subCount = (int)$pdo->query('SELECT COUNT(*) FROM newsletter_subscribers')->fetchColumn();
$newsletters = $pdo->query('SELECT * FROM newsletters ORDER BY id DESC')->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="admin-topbar">
  <div class="admin-topbar-title">
    <h1><?= h($page_title) ?></h1>
    <p><?= h($page_subtitle) ?></p>
  </div>
  <div class="admin-topbar-actions">
    <?php if ($action === 'create' || $action === 'edit' || $action === 'preview'): ?>
      <a href="newsletters.php" class="btn btn-secondary">&larr; Back to Newsletters</a>
    <?php else: ?>
      <a href="newsletters.php?action=create" class="btn btn-primary">+ Create New Newsletter</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($msg): ?>
  <div class="alert alert-success"><?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
  <div class="alert alert-danger"><?= h($err) ?></div>
<?php endif; ?>

<!-- QUICK STATS CARDS -->
<?php if ($action === 'list'): ?>
  <div class="admin-stats-grid" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:24px;">
    <div class="admin-stat-card" style="background:#1e293b; border:1px solid #334155; border-radius:12px; padding:18px;">
      <div style="font-size:12px; color:var(--text-dim); text-transform:uppercase; font-weight:700;">Subscribed Audience</div>
      <div style="font-size:26px; font-weight:800; color:#38bdf8; margin-top:4px;"><?= number_format($subCount) ?> Users</div>
    </div>
    <div class="admin-stat-card" style="background:#1e293b; border:1px solid #334155; border-radius:12px; padding:18px;">
      <div style="font-size:12px; color:var(--text-dim); text-transform:uppercase; font-weight:700;">Total Campaigns</div>
      <div style="font-size:26px; font-weight:800; color:#10b981; margin-top:4px;"><?= count($newsletters) ?></div>
    </div>
  </div>
<?php endif; ?>

<?php if ($action === 'create' || $action === 'edit'): ?>
  <!-- CREATE / EDIT FORM -->
  <div class="admin-card" style="max-width: 820px; margin: 0 auto 30px;">
    <div class="admin-card-header">
      <h3><?= $action === 'create' ? 'Compose New Newsletter' : 'Edit Newsletter Draft: ' . h($editNewsletter['title']) ?></h3>
    </div>
    <div class="admin-card-body">
      <form method="post" action="newsletters.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= get_admin_csrf_token() ?>">
        <input type="hidden" name="sub_action" value="<?= $action ?>">
        <?php if ($action === 'edit'): ?>
          <input type="hidden" name="edit_id" value="<?= (int)$editNewsletter['id'] ?>">
        <?php endif; ?>

        <div class="form-group">
          <label>Email Subject Line <span style="color:var(--danger)">*</span></label>
          <input type="text" name="subject" class="form-control" required placeholder="e.g. Special Autumn Travel Offers Across Pakistan 🏔️" value="<?= h($editNewsletter['subject'] ?? '') ?>">
          <small style="color:var(--text-dim);">This appears in the subscriber's email inbox.</small>
        </div>

        <div class="form-group">
          <label>Newsletter Headline / Banner Title <span style="color:var(--danger)">*</span></label>
          <input type="text" name="title" class="form-control" required placeholder="e.g. Northern Pakistan Expedition: Save 20% on Buses & Trains" value="<?= h($editNewsletter['title'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label>Message Content / Story <span style="color:var(--danger)">*</span></label>
          <textarea name="content" class="form-control" rows="8" required placeholder="Write your newsletter announcement, tour specials, event recommendations..."><?= h($editNewsletter['content'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
          <label>Upload Newsletter Header Image (Optional — JPG, PNG, WEBP — Max 5MB)</label>
          <input type="file" name="newsletter_image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
          <input type="hidden" name="existing_image" value="<?= h($editNewsletter['image_path'] ?? '') ?>">
          <?php if (!empty($editNewsletter['image_path'])): ?>
            <div style="font-size:12px; color:var(--text-dim); margin-top:6px;">
              Current Banner: <code><?= h($editNewsletter['image_path']) ?></code>
              &bull; <a href="../<?= h($editNewsletter['image_path']) ?>" target="_blank" style="color:var(--accent);">View Image</a>
            </div>
          <?php endif; ?>
        </div>

        <div style="display:flex; gap:12px; margin-top:24px;">
          <button type="submit" class="btn btn-primary"><?= $action === 'create' ? 'Save as Draft' : 'Save Changes' ?></button>
          <a href="newsletters.php" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

<?php elseif ($action === 'preview' && $editNewsletter): ?>
  <!-- NEWSLETTER LIVE PREVIEW -->
  <div class="admin-card" style="max-width: 720px; margin: 0 auto 30px;">
    <div class="admin-card-header" style="display:flex; justify-content:space-between; align-items:center;">
      <h3>📧 Email Broadcast Preview</h3>
      <div>
        <form method="post" action="newsletters.php" style="display:inline;" onsubmit="return confirm('Send this newsletter to all <?= $subCount ?> subscriber(s)?');">
          <input type="hidden" name="csrf_token" value="<?= get_admin_csrf_token() ?>">
          <input type="hidden" name="sub_action" value="send">
          <input type="hidden" name="send_id" value="<?= (int)$editNewsletter['id'] ?>">
          <button type="submit" class="btn btn-primary">🚀 Send Broadcast Now</button>
        </form>
        <a href="newsletters.php?action=edit&id=<?= (int)$editNewsletter['id'] ?>" class="btn btn-secondary">Edit Draft</a>
      </div>
    </div>
    <div class="admin-card-body" style="background:#0f172a; padding:24px; border-radius:8px;">
      <div style="background:#ffffff; color:#1e293b; border-radius:12px; overflow:hidden; max-width:600px; margin:0 auto; box-shadow:0 10px 25px rgba(0,0,0,0.3);">
        <div style="background:linear-gradient(135deg, #0f172a 0%, #1e293b 100%); padding:24px; text-align:center; border-bottom:3px solid #10b981;">
          <h2 style="font-size:22px; font-weight:900; color:#fff; margin:0; text-transform:uppercase;">WAY<span style="color:#10b981;">FARE</span></h2>
          <div style="color:#94a3b8; font-size:12px;">Smart Travel, Attractions &amp; Event Platform</div>
        </div>
        <div style="padding:28px;">
          <?php if (!empty($editNewsletter['image_path'])): ?>
            <div style="text-align:center; margin-bottom:20px; border-radius:8px; overflow:hidden;">
              <img src="../<?= h($editNewsletter['image_path']) ?>" alt="Banner" style="max-width:100%; height:auto; border-radius:8px;">
            </div>
          <?php endif; ?>
          <h3 style="font-size:20px; font-weight:800; color:#0f172a; margin:0 0 14px 0;"><?= h($editNewsletter['title']) ?></h3>
          <div style="font-size:14.5px; line-height:1.7; color:#334155;">
            <?= nl2br(h($editNewsletter['content'])) ?>
          </div>
          <div style="text-align:center; margin:24px 0;">
            <span style="display:inline-block; background:#10b981; color:#ffffff; font-weight:700; font-size:14px; padding:12px 24px; border-radius:8px;">Explore on Wayfare &rarr;</span>
          </div>
        </div>
        <div style="background:#f1f5f9; padding:18px; text-align:center; font-size:12px; color:#64748b; border-top:1px solid #e2e8f0;">
          &copy; <?= date('Y') ?> Wayfare Tickets Ltd. &bull; You are receiving this because you subscribed to updates.
        </div>
      </div>
    </div>
  </div>

<?php else: ?>
  <!-- NEWSLETTERS DIRECTORY -->
  <div class="admin-card">
    <div class="admin-card-header">
      <h3>All Newsletter Campaigns (<?= count($newsletters) ?>)</h3>
    </div>
    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Subject &amp; Headline</th>
            <th>Status</th>
            <th>Recipients</th>
            <th>Created</th>
            <th>Sent Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($newsletters)): ?>
            <?php foreach ($newsletters as $n): ?>
              <tr>
                <td>#<?= (int)$n['id'] ?></td>
                <td>
                  <strong><?= h($n['title']) ?></strong>
                  <div style="font-size:12px; color:var(--text-dim);">Subject: <?= h($n['subject']) ?></div>
                </td>
                <td>
                  <?php if ($n['status'] === 'sent'): ?>
                    <span class="badge badge-success">✓ Sent Broadcast</span>
                  <?php else: ?>
                    <span class="badge badge-warning">Draft</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?= $n['status'] === 'sent' ? '<strong>' . number_format($n['recipient_count']) . '</strong> users' : '<span style="color:var(--text-dim);">Not sent</span>' ?>
                </td>
                <td><?= date('M j, Y', strtotime($n['created_at'])) ?></td>
                <td><?= $n['sent_at'] ? date('M j, Y g:i A', strtotime($n['sent_at'])) : '—' ?></td>
                <td>
                  <div style="display:flex; gap:6px; align-items:center;">
                    <a href="newsletters.php?action=preview&id=<?= (int)$n['id'] ?>" class="btn btn-sm btn-outline-primary">Preview</a>
                    <?php if ($n['status'] === 'draft'): ?>
                      <a href="newsletters.php?action=edit&id=<?= (int)$n['id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
                      <form method="post" action="newsletters.php" onsubmit="return confirm('Send newsletter \'<?= addslashes($n['title']) ?>\' to all <?= $subCount ?> subscribers?');" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= get_admin_csrf_token() ?>">
                        <input type="hidden" name="sub_action" value="send">
                        <input type="hidden" name="send_id" value="<?= (int)$n['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-primary">Send</button>
                      </form>
                    <?php endif; ?>
                    <form method="post" action="newsletters.php" onsubmit="return confirm('Delete newsletter \'<?= addslashes($n['title']) ?>\'?');" style="margin:0;">
                      <input type="hidden" name="csrf_token" value="<?= get_admin_csrf_token() ?>">
                      <input type="hidden" name="sub_action" value="delete">
                      <input type="hidden" name="delete_id" value="<?= (int)$n['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="7" style="text-align:center; padding:30px; color:var(--text-dim);">No newsletters created yet. Click "+ Create New Newsletter" to start.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
