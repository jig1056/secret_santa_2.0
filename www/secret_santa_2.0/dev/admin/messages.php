<?php
// ============================================================
// admin/messages.php
// Create/edit message templates and send via email or SMS.
// Admin only.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mailer.php';
requireAdmin();

$pdo     = getDB();
$msg     = '';
$msgType = '';
$editing = null;
$addMode = isset($_GET['add']);

// ------------------------------------------------------------
// All roles (including all_roles for message targeting)
// ------------------------------------------------------------
$allRoles = $pdo->query("SELECT ROLE_ID, ROLE_NAME FROM SS_ROLES WHERE ROLE_ID != 'all_roles' ORDER BY SORT_ORDER ASC")->fetchAll();

// Role descriptions from SS_CONFIG (ROLE_DESC_* keys)
$roleDescRows = $pdo->query("
    SELECT CONFIG_KEY, CONFIG_VALUE FROM SS_CONFIG
    WHERE CONFIG_KEY LIKE 'ROLE_DESC_%'
")->fetchAll();
$roleDescs = [];
foreach ($roleDescRows as $rd) {
    $key = strtolower(str_replace('ROLE_DESC_', '', $rd['CONFIG_KEY']));
    $roleDescs[$key] = $rd['CONFIG_VALUE'];
}

// ------------------------------------------------------------
// Helper: save allowed roles for a message
// ------------------------------------------------------------
function saveMessageRoles(string $messageId, array $selectedRoleIds, PDO $pdo): void {
    $pdo->prepare("DELETE FROM SS_MESSAGE_ROLES WHERE MESSAGE_ID = ?")->execute([$messageId]);
    $ins = $pdo->prepare("INSERT IGNORE INTO SS_MESSAGE_ROLES (MESSAGE_ID, ROLE_ID) VALUES (?, ?)");
    foreach ($selectedRoleIds as $roleId) {
        $ins->execute([$messageId, $roleId]);
    }
}

// ------------------------------------------------------------
// Build a map of USER_ID => [role_keys] for all active users
// Used by the send logic for role-based filtering
// ------------------------------------------------------------
function loadAllUserRoles(PDO $pdo): array {
    $stmt = $pdo->query("
        SELECT ur.USER_ID, r.ROLE_ID
        FROM SS_USER_ROLES ur
        JOIN SS_ROLES r ON r.ROLE_ID = ur.ROLE_ID
        JOIN SS_USERS u ON u.USER_ID = ur.USER_ID
        WHERE u.STATUS = 'ACTIVE'
    ");
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['USER_ID']][] = $row['ROLE_ID'];
    }
    return $map;
}

// ------------------------------------------------------------
// Handle POST actions
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // -- ADD template --
    if ($action === 'add') {
        $messageId       = strtoupper(trim(preg_replace('/[^A-Z0-9_]/i', '', $_POST['message_id'] ?? '')));
        $name            = trim($_POST['message_name'] ?? '');
        $body            = trim($_POST['message_body'] ?? '');
        $selectedRoleIds = (array)($_POST['allowed_roles'] ?? []);

        // Validate MESSAGE_ID format: uppercase letters, digits, underscores only
        $idValid = $messageId && preg_match('/^[A-Z0-9_]{1,50}$/', $messageId);

        // Check uniqueness
        $idTaken = false;
        if ($idValid) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM SS_MESSAGES WHERE MESSAGE_ID = ?");
            $chk->execute([$messageId]);
            $idTaken = $chk->fetchColumn() > 0;
        }

        if (!$idValid) {
            $msg     = 'Message ID is required and may only contain uppercase letters, digits, and underscores (max 50 chars).';
            $msgType = 'error';
            $addMode = true;
        } elseif ($idTaken) {
            $msg     = "Message ID \"{$messageId}\" is already in use. Choose a different ID.";
            $msgType = 'error';
            $addMode = true;
        } elseif (!$name || !$body) {
            $msg     = 'Message name and body are required.';
            $msgType = 'error';
            $addMode = true;
        } else {
            $isInternal = isset($_POST['is_internal']) ? 1 : 0;
            $pdo->prepare("INSERT INTO SS_MESSAGES (MESSAGE_ID, MESSAGE_NAME, MESSAGE_BODY, IS_INTERNAL) VALUES (?, ?, ?, ?)")
                ->execute([$messageId, $name, $body, $isInternal]);
            saveMessageRoles($messageId, $selectedRoleIds, $pdo);
            $warnParam = empty($selectedRoleIds) ? '&warn=no_roles' : '';
            header('Location: ?edit=' . urlencode($messageId) . '&saved=1' . $warnParam);
            exit;
        }

    // -- UPDATE template --
    } elseif ($action === 'update') {
        $messageId       = trim($_POST['message_id'] ?? '');
        $name            = trim($_POST['message_name']  ?? '');
        $body            = trim($_POST['message_body']  ?? '');
        $selectedRoleIds = (array)($_POST['allowed_roles'] ?? []);

        if (!$name || !$body) {
            $msg     = 'Message name and body are required.';
            $msgType = 'error';
            $stmt = $pdo->prepare("SELECT * FROM SS_MESSAGES WHERE MESSAGE_ID = ?");
            $stmt->execute([$messageId]);
            $editing = $stmt->fetch() ?: null;
        } else {
            $isInternal = isset($_POST['is_internal']) ? 1 : 0;
            $pdo->prepare("UPDATE SS_MESSAGES SET MESSAGE_NAME=?,MESSAGE_BODY=?,IS_INTERNAL=?,UPDATED_AT=NOW() WHERE MESSAGE_ID=?")
                ->execute([$name, $body, $isInternal, $messageId]);
            saveMessageRoles($messageId, $selectedRoleIds, $pdo);
            $msg     = empty($selectedRoleIds)
                ? '⚠️ Template saved, but no eligible roles are assigned — this message cannot be sent to anyone until roles are added.'
                : 'Message template updated.';
            $msgType = empty($selectedRoleIds) ? 'warning' : 'success';
            // Reload so the edit form stays open after save
            $stmt = $pdo->prepare("SELECT * FROM SS_MESSAGES WHERE MESSAGE_ID = ?");
            $stmt->execute([$messageId]);
            $editing = $stmt->fetch() ?: null;
        }

    // -- DELETE template --
    } elseif ($action === 'delete') {
        $messageId = trim($_POST['message_id'] ?? '');
        $row = $pdo->prepare("SELECT MESSAGE_NAME FROM SS_MESSAGES WHERE MESSAGE_ID = ?");
        $row->execute([$messageId]);
        $name = $row->fetchColumn();
        $pdo->prepare("DELETE FROM SS_MESSAGES WHERE MESSAGE_ID = ?")->execute([$messageId]);
        $msg     = "Message template \"{$name}\" deleted.";
        $msgType = 'success';

    // -- CLEAR log --
    } elseif ($action === 'clear_log') {
        $pdo->exec("DELETE FROM SS_MESSAGE_LOG");
        $msg     = 'Send log cleared.';
        $msgType = 'success';

    // -- SEND --
    } elseif ($action === 'send') {
        $messageId     = trim($_POST['message_id'] ?? '');
        $channel       = $_POST['channel']           ?? 'EMAIL';
        $targetType    = $_POST['target_type']        ?? 'all';
        $targetUserIds = (array)($_POST['target_users'] ?? []);
        $linkPurpose   = ($_POST['link_purpose'] ?? 'SETUP') === 'RESET' ? 'RESET' : 'SETUP';
        $linkExpiryHrs = (int)($_POST['link_expiry_hours'] ?? 0);
        if ($linkExpiryHrs < 1 || $linkExpiryHrs > 720) {
            $linkExpiryHrs = (int) getConfig('SETUP_LINK_EXPIRY_HOURS', '168');
        }

        // Load template
        $tplStmt = $pdo->prepare("SELECT * FROM SS_MESSAGES WHERE MESSAGE_ID = ?");
        $tplStmt->execute([$messageId]);
        $template = $tplStmt->fetch();

        if (!$template) {
            $msg     = 'Message template not found.';
            $msgType = 'error';
        } elseif ($targetType === 'individual' && empty(array_filter($targetUserIds))) {
            $msg     = 'Please select at least one user.';
            $msgType = 'error';
            $stmt = $pdo->prepare("SELECT * FROM SS_MESSAGES WHERE MESSAGE_ID = ?");
            $stmt->execute([$messageId]);
            $editing = $stmt->fetch() ?: null;
        } else {
            // ---- Get message's allowed role IDs ----
            $mrStmt = $pdo->prepare("SELECT ROLE_ID FROM SS_MESSAGE_ROLES WHERE MESSAGE_ID = ?");
            $mrStmt->execute([$messageId]);
            $allowedRoleIds = $mrStmt->fetchAll(PDO::FETCH_COLUMN);

            // ---- Build recipient pool (keyed array = no duplicates) ----
            $recipientIds = [];

            if ($targetType === 'all') {
                // Everyone with an allowed role
                if (!empty($allowedRoleIds)) {
                    $ph    = implode(',', array_fill(0, count($allowedRoleIds), '?'));
                    $rStmt = $pdo->prepare("
                        SELECT DISTINCT u.USER_ID FROM SS_USERS u
                        JOIN SS_USER_ROLES ur ON ur.USER_ID = u.USER_ID
                        WHERE ur.ROLE_ID IN ({$ph}) AND u.STATUS = 'ACTIVE'
                    ");
                    $rStmt->execute($allowedRoleIds);
                    foreach ($rStmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                        $recipientIds[$uid] = true;
                    }
                }
            } else {
                // Individually selected (UI only shows eligible users, so no secondary filter needed)
                foreach ($targetUserIds as $uid) {
                    if ($uid) $recipientIds[$uid] = true;
                }
            }

            if (empty($recipientIds)) {
                $msg     = 'No eligible recipients found. Make sure this message has Eligible Roles assigned.';
                $msgType = 'error';
                $stmt = $pdo->prepare("SELECT * FROM SS_MESSAGES WHERE MESSAGE_ID = ?");
                $stmt->execute([$messageId]);
                $editing = $stmt->fetch() ?: null;
            } else {
                // ---- Fetch full user records ----
                $uidList = array_keys($recipientIds);
                $placeholders = implode(',', array_fill(0, count($uidList), '?'));
                $uStmt = $pdo->prepare("SELECT * FROM SS_USERS WHERE USER_ID IN ({$placeholders})");
                $uStmt->execute($uidList);
                $recipients = $uStmt->fetchAll();

                $sent     = 0;
                $failed   = 0;
                $xmasYear = getConfig('XMAS_YEAR', date('Y'));

                // Remove execution time limit and keep running even if browser disconnects
                set_time_limit(0);
                ignore_user_abort(true);

                // Create one keepalive SMTP connection for the whole batch (email only)
                $bulkMailer = null;
                if ($channel === 'EMAIL' || $channel === 'BOTH') {
                    $bulkMailer = createBulkMailer();
                }

                // Templates containing {PASSWORD_RESET_LINK} get a unique one-time link per recipient
                $needsLink = str_contains($template['MESSAGE_BODY'], '{PASSWORD_RESET_LINK}');

                foreach ($recipients as $recipient) {
                    if ($needsLink) {
                        $expiryMins = $linkExpiryHrs * 60;
                        $pwLink     = createPasswordLink($pdo, $recipient['USER_ID'], $expiryMins, $linkPurpose);
                    } else {
                        $expiryMins = (int) getConfig('RESET_TOKEN_EXPIRY_MINS', 30);
                        $pwLink     = APP_URL . '/reset_password.php';
                    }
                    $plainBody = str_replace(
                        ['{FIRST_NAME}', '{LAST_NAME}', '{YEAR}', '{DATE_GIFT_DEADLINE}', '{DATE_SANTA_MATCH}', '{PASSWORD_RESET_LINK}', '{RESET_EXPIRY_MINS}', '{RESET_TOKEN_EXPIRY_MINS}', '{LINK_EXPIRY}', '{WEB_SITE_URL}'],
                        [$recipient['FIRST_NAME'], $recipient['LAST_NAME'], $xmasYear, getConfig('DATE_GIFT_DEADLINE', 'TBD'), getConfig('DATE_SANTA_MATCH', 'TBD'), $pwLink, $expiryMins, $expiryMins, formatExpiry($expiryMins), APP_URL],
                        $template['MESSAGE_BODY']
                    );
                    $toName = $recipient['FIRST_NAME'] . ' ' . $recipient['LAST_NAME'];
                    $status = 'SENT';

                    if ($channel === 'EMAIL' || $channel === 'BOTH') {
                        $subject  = getConfig('MAIL_SUBJECT', 'Secret Santa') . ' - ' . $xmasYear;
                        $htmlBody = wrapHtmlEmail(
                            "It's Secret Santa Time!",
                            $template['MESSAGE_NAME'],
                            $plainBody,
                            $xmasYear,
                            false,
                            $recipient['FIRST_NAME']
                        );
                        $mailResult = sendMailBulk($bulkMailer, $recipient['EMAIL'], $toName, $subject, $htmlBody, true);
                        if ($mailResult !== true) {
                            error_log("Mail failed to {$recipient['EMAIL']}: {$mailResult}");
                            $status = 'FAILED';
                            $failed++;
                        }
                    }

                    if ($channel === 'SMS' || $channel === 'BOTH') {
                        if (!empty($recipient['PHONE'])) {
                            $smsResult = sendSMS($recipient['PHONE'], $plainBody);
                            if ($smsResult !== true) {
                                error_log("SMS failed to {$recipient['PHONE']}: {$smsResult}");
                                $status = 'FAILED';
                                $failed++;
                            }
                        }
                    }

                    $pdo->prepare("INSERT INTO SS_MESSAGE_LOG (MESSAGE_ID, USER_ID, CHANNEL, STATUS, XMAS_YEAR, SENT_AT) VALUES (?, ?, ?, ?, ?, NOW())")
                        ->execute([$messageId, $recipient['USER_ID'], $channel, $status, $xmasYear]);
                    $sent++;
                }

                // Close the keepalive SMTP connection
                if ($bulkMailer) {
                    $bulkMailer->smtpClose();
                }

                $succeeded = $sent - $failed;
                if ($failed > 0) {
                    $msg     = "⚠️ Sent to {$succeeded} of {$sent} recipients. {$failed} failed — check the send log.";
                    $msgType = 'error';
                } else {
                    $msg     = "✅ Message sent to {$sent} recipient" . ($sent !== 1 ? 's' : '') . " via {$channel}.";
                    $msgType = 'success';
                }

                // Keep send panel open
                $stmt = $pdo->prepare("SELECT * FROM SS_MESSAGES WHERE MESSAGE_ID = ?");
                $stmt->execute([$messageId]);
                $editing = $stmt->fetch() ?: null;
            }
        }
    }
}

// Flash message from redirect after create
if (isset($_GET['saved']) && !$msg) {
    if (isset($_GET['warn']) && $_GET['warn'] === 'no_roles') {
        $msg     = '⚠️ Template created, but no eligible roles are assigned — this message cannot be sent to anyone until roles are added.';
        $msgType = 'warning';
    } else {
        $msg     = 'Message template created successfully.';
        $msgType = 'success';
    }
}

// Load edit target from GET
if (!$editing && isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM SS_MESSAGES WHERE MESSAGE_ID = ?");
    $stmt->execute([$_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

// True when arriving directly from the template list via the Send button
$showSend = isset($_GET['show_send']);

// Current allowed roles for the message being edited
$editingAllowedRoleIds = [];
if ($editing) {
    $stmt = $pdo->prepare("SELECT ROLE_ID FROM SS_MESSAGE_ROLES WHERE MESSAGE_ID = ?");
    $stmt->execute([$editing['MESSAGE_ID']]);
    $editingAllowedRoleIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

// All templates with their allowed roles
$templates = $pdo->query("SELECT * FROM SS_MESSAGES ORDER BY MESSAGE_NAME ASC")->fetchAll();

// Allowed roles per template (for table display)
$templateRolesMap = [];
$trStmt = $pdo->query("
    SELECT mr.MESSAGE_ID, r.ROLE_ID, r.ROLE_NAME
    FROM SS_MESSAGE_ROLES mr
    JOIN SS_ROLES r ON r.ROLE_ID = mr.ROLE_ID
    ORDER BY r.SORT_ORDER ASC
");
foreach ($trStmt->fetchAll() as $row) {
    $templateRolesMap[$row['MESSAGE_ID']][] = $row;
}

// Eligible users for individual targeting — only those with this message's allowed roles
$eligibleUsers = [];
if ($editing && !empty($editingAllowedRoleIds)) {
    $ph    = implode(',', array_fill(0, count($editingAllowedRoleIds), '?'));
    $euStmt = $pdo->prepare("
        SELECT DISTINCT u.USER_ID, u.FIRST_NAME, u.LAST_NAME
        FROM SS_USERS u
        JOIN SS_USER_ROLES ur ON ur.USER_ID = u.USER_ID
        WHERE ur.ROLE_ID IN ({$ph}) AND u.STATUS = 'ACTIVE'
        ORDER BY u.FIRST_NAME ASC, u.LAST_NAME ASC
    ");
    $euStmt->execute($editingAllowedRoleIds);
    $eligibleUsers = $euStmt->fetchAll();
}

// Send log — no limit, fetch all
$logStmt = $pdo->query("
    SELECT l.*, m.MESSAGE_NAME, u.FIRST_NAME, u.LAST_NAME
    FROM SS_MESSAGE_LOG l
    JOIN SS_MESSAGES m ON m.MESSAGE_ID = l.MESSAGE_ID
    JOIN SS_USERS u ON u.USER_ID = l.USER_ID
    ORDER BY l.SENT_AT DESC
");
$logs = $logStmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1 class="page-title">✉️ Message Center</h1>
    <a href="?add=1" class="btn btn-primary">+ New Template</a>
</div>

<?php if ($msg): ?>
<div class="alert alert-<?= in_array($msgType, ['success','warning','info']) ? $msgType : 'error' ?>"><?= h($msg) ?></div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- ADD Template Form                                             -->
<!-- ============================================================ -->
<?php if ($addMode && !$editing): ?>
<div class="card card-accent-red">
    <div class="card-title">➕ New Message Template</div>
    <form method="POST" action="">
        <input type="hidden" name="action" value="add">
        <div class="form-group">
            <label for="message_id">Message ID <span class="required">*</span></label>
            <input type="text" id="message_id" name="message_id" required maxlength="50"
                   pattern="[A-Z0-9_]+" title="Uppercase letters, digits, and underscores only"
                   placeholder="e.g. SS_WELCOME_MESSAGE"
                   value="<?= h(strtoupper($_POST['message_id'] ?? '')) ?>">
            <div class="field-hint">Uppercase letters, digits, and underscores only. <strong>Cannot be changed after saving.</strong></div>
        </div>
        <div class="form-group">
            <label for="message_name">Template Name <span class="required">*</span></label>
            <input type="text" id="message_name" name="message_name" required maxlength="150"
                   placeholder="e.g. Welcome Message"
                   value="<?= h($_POST['message_name'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="message_body">Message Body <span class="required">*</span></label>
            <textarea id="message_body" name="message_body" required rows="5"
                      placeholder="Use {FIRST_NAME}, {LAST_NAME}, {YEAR} as placeholders."><?= h($_POST['message_body'] ?? '') ?></textarea>
            <div class="field-hint">Placeholders: <code>{FIRST_NAME}</code> <code>{LAST_NAME}</code> <code>{YEAR}</code> <code>{DATE_GIFT_DEADLINE}</code> <code>{DATE_SANTA_MATCH}</code> <code>{PASSWORD_RESET_LINK}</code> <code>{LINK_EXPIRY}</code> <code>{RESET_TOKEN_EXPIRY_MINS}</code> <code>{WEB_SITE_URL}</code></div>
        </div>
        <div class="form-group">
            <label>Eligible Roles <span class="optional">(optional)</span></label>
            <div class="field-hint" style="margin-bottom:0.5rem;">This message can only be sent to users who have one of these roles. <strong>Without roles, the template cannot be sent to anyone.</strong></div>
            <div class="role-grid" id="roleGrid_add"></div>
            <button type="button" class="btn btn-sm btn-add-role" id="addRoleBtn_add"
                    onclick="addAllowedRoleRow('add')">+ Add Role</button>
        </div>
        <div class="form-group">
            <label class="checkbox-label">
                <input type="checkbox" name="is_internal" value="1"
                       <?= !empty($_POST['is_internal']) ? 'checked' : '' ?>>
                Internal System Use
            </label>
            <div class="field-hint">When checked, this message cannot be sent manually — the Send button will be hidden.</div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save Template</button>
            <a href="<?= APP_URL ?>/admin/messages.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    initAllowedRoleGrid('add', <?= json_encode((array)($_POST['allowed_roles'] ?? [])) ?>);
});
</script>
<?php endif; ?>

<!-- ============================================================ -->
<!-- EDIT Template + SEND Panel                                    -->
<!-- ============================================================ -->
<?php if ($editing): ?>
<a href="<?= APP_URL ?>/admin/messages.php" class="back-link">← Return to List</a>
<div class="card card-accent-red" id="editFormCard">
    <div class="card-title-row" style="display:flex;align-items:baseline;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:0.5rem;">
        <div class="card-title" style="margin-bottom:0;">✏️ Edit Template: <em><?= h($editing['MESSAGE_NAME']) ?></em></div>
        <div style="font-size:0.8rem;color:#999;white-space:nowrap;">Last updated: <?= date('M j, Y g:ia', strtotime($editing['UPDATED_AT'])) ?></div>
    </div>
    <form method="POST" action="">
        <input type="hidden" name="action"     value="update">
        <input type="hidden" name="message_id" value="<?= h($editing['MESSAGE_ID']) ?>">
        <div class="form-group">
            <label>Message ID</label>
            <div class="message-id-display"><code><?= h($editing['MESSAGE_ID']) ?></code></div>
            <div class="field-hint">Message ID cannot be changed after creation.</div>
        </div>
        <div class="form-group">
            <label for="message_name">Template Name <span class="required">*</span></label>
            <input type="text" id="message_name" name="message_name" required maxlength="150"
                   value="<?= h($editing['MESSAGE_NAME']) ?>">
        </div>
        <div class="form-group">
            <label for="message_body">Message Body <span class="required">*</span></label>
            <textarea id="message_body" name="message_body" required rows="5"><?= h($editing['MESSAGE_BODY']) ?></textarea>
            <div class="field-hint">Placeholders: <code>{FIRST_NAME}</code> <code>{LAST_NAME}</code> <code>{YEAR}</code> <code>{DATE_GIFT_DEADLINE}</code> <code>{DATE_SANTA_MATCH}</code> <code>{PASSWORD_RESET_LINK}</code> <code>{LINK_EXPIRY}</code> <code>{RESET_TOKEN_EXPIRY_MINS}</code> <code>{WEB_SITE_URL}</code></div>
        </div>
        <div class="form-group">
            <label>Eligible Roles <span class="optional">(optional)</span></label>
            <div class="field-hint" style="margin-bottom:0.5rem;">This message can only be sent to users who have one of these roles. <strong>Without roles, the template cannot be sent to anyone.</strong></div>
            <div class="role-grid" id="roleGrid_edit"></div>
            <button type="button" class="btn btn-sm btn-add-role" id="addRoleBtn_edit"
                    onclick="addAllowedRoleRow('edit')">+ Add Role</button>
        </div>
        <div class="form-group">
            <label class="checkbox-label">
                <input type="checkbox" name="is_internal" value="1" id="isInternalChk"
                       <?= !empty($editing['IS_INTERNAL']) ? 'checked' : '' ?>
                       onchange="updateSendBtnVisibility()">
                Internal System Use
            </label>
            <div class="field-hint">When checked, this message cannot be sent manually — the Send button will be hidden.</div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <button type="button" class="btn btn-danger"
                    onclick="if(confirm('Delete this message template?')) document.getElementById('delMsg<?= h($editing['MESSAGE_ID']) ?>').submit()">
                Delete
            </button>
            <button type="button" class="btn btn-secondary" id="showSendBtn" onclick="toggleSendPanel()"
                    <?= !empty($editing['IS_INTERNAL']) ? 'style="display:none;"' : '' ?>>
                📤 Send Message
            </button>
            <a href="<?= APP_URL ?>/admin/messages.php" class="btn btn-secondary">↩ Return to List</a>
        </div>
    </form>
    <form id="delMsg<?= h($editing['MESSAGE_ID']) ?>" method="POST" action="" style="display:none;">
        <input type="hidden" name="action"     value="delete">
        <input type="hidden" name="message_id" value="<?= h($editing['MESSAGE_ID']) ?>">
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    initAllowedRoleGrid('edit', <?= json_encode($editingAllowedRoleIds) ?>);
});
</script>

<!-- SEND Panel -->
<?php
// Get this message's allowed roles for display in the send panel
$editingAllowedRoles = $templateRolesMap[$editing['MESSAGE_ID']] ?? [];
$editingHasAllRoles  = !empty(array_filter($editingAllowedRoles, fn($r) => $r['ROLE_ID'] === 'all_roles'));

// Password link options (only shown when the template uses {PASSWORD_RESET_LINK})
$editingNeedsLink  = str_contains($editing['MESSAGE_BODY'], '{PASSWORD_RESET_LINK}');
$linkExpiryDefault = (int) getConfig('SETUP_LINK_EXPIRY_HOURS', '168');
$linkExpiryOptions = [2 => '2 hours', 24 => '24 hours', 72 => '72 hours', 168 => '7 days', 336 => '14 days'];
if (!isset($linkExpiryOptions[$linkExpiryDefault])) {
    $linkExpiryOptions[$linkExpiryDefault] = formatExpiry($linkExpiryDefault * 60);
    ksort($linkExpiryOptions);
}
?>
<div class="card card-accent-red send-card" id="sendPanel" style="display:none;">
    <div class="card-title">📤 <em><?= h($editing['MESSAGE_NAME']) ?></em></div>

    <?php if (!empty($editingAllowedRoles)): ?>
    <div class="allowed-roles-notice">
        <strong>Eligible roles:</strong>
        <?php foreach ($editingAllowedRoles as $r): ?>
        <span class="badge badge-role-<?= h($r['ROLE_ID']) ?>"><?= h($r['ROLE_NAME']) ?></span>
        <?php endforeach; ?>
        <?php if (!empty($eligibleUsers)): ?>
        <button type="button" class="eligible-users-toggle" onclick="toggleEligibleUsers()">
            <?= count($eligibleUsers) ?> eligible user<?= count($eligibleUsers) !== 1 ? 's' : '' ?> ▾
        </button>
        <?php endif; ?>
    </div>
    <?php if (!empty($eligibleUsers)): ?>
    <div id="eligibleUsersList" style="display:none;">
        <div class="eligible-users-grid">
            <?php foreach ($eligibleUsers as $u): ?>
            <div class="eligible-user-chip"><?= h($u['FIRST_NAME']) ?> <?= h($u['LAST_NAME']) ?></div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <form method="POST" action="">
        <input type="hidden" name="action"     value="send">
        <input type="hidden" name="message_id" value="<?= h($editing['MESSAGE_ID']) ?>">

        <!-- Send To -->
        <div class="form-group" style="max-width:260px;">
            <label for="target_type">Send To <span class="required">*</span></label>
            <select id="target_type" name="target_type" onchange="updateTargetUI()">
                <option value="all">All eligible users</option>
                <option value="individual">Select individuals</option>
            </select>
            <div id="individualPanel" style="display:none; margin-top:0.75rem;">
                <?php if (empty($eligibleUsers)): ?>
                <p class="muted" style="font-size:0.9rem;">No active users have the allowed roles for this message.</p>
                <?php else: ?>
                <select name="target_users[]" multiple size="<?= min(8, count($eligibleUsers)) ?>" class="user-multiselect">
                    <?php foreach ($eligibleUsers as $u): ?>
                    <option value="<?= h($u['USER_ID']) ?>">
                        <?= h($u['FIRST_NAME']) ?> <?= h($u['LAST_NAME']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <div class="field-hint">Hold Ctrl / Cmd to select multiple. Only users with this message's allowed roles are listed.</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Channel + Preview row -->
        <div class="send-bottom-row">
            <div class="form-group" style="max-width:200px;">
                <label for="channel">Channel <span class="required">*</span></label>
                <select id="channel" name="channel">
                    <option value="EMAIL">Email</option>
                    <option value="SMS">SMS</option>
                    <option value="BOTH">Both</option>
                </select>
            </div>
        </div>

        <?php if ($editingNeedsLink): ?>
        <!-- Password link options -->
        <div class="pw-link-box">
            <div class="pw-link-title">🔑 This message includes a password link</div>
            <p class="pw-link-desc">Each recipient gets their own one-time link to set their password. Sending replaces any earlier unused link for that person.</p>
            <div class="pw-link-row">
                <div class="form-group">
                    <label for="link_purpose">Link Type</label>
                    <select id="link_purpose" name="link_purpose">
                        <option value="SETUP">Welcome — set your password</option>
                        <option value="RESET">Password reset</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="linkExpiry">Link Expires After</label>
                    <select id="linkExpiry" name="link_expiry_hours" onchange="updateLinkExpiryPreview()">
                        <?php foreach ($linkExpiryOptions as $hrs => $label): ?>
                        <option value="<?= $hrs ?>"<?= $hrs === $linkExpiryDefault ? ' selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="field-hint">Default comes from the <code>SETUP_LINK_EXPIRY_HOURS</code> config setting.</div>
        </div>
        <?php endif; ?>

        <!-- Preview -->
        <?php
        // Sentinels are swapped for HTML after escaping
        $previewExpiryMins = $editingNeedsLink ? $linkExpiryDefault * 60 : (int) getConfig('RESET_TOKEN_EXPIRY_MINS', '30');
        $previewHtml = nl2br(h(str_replace(
            ['{FIRST_NAME}', '{LAST_NAME}', '{YEAR}', '{DATE_GIFT_DEADLINE}', '{DATE_SANTA_MATCH}', '{PASSWORD_RESET_LINK}', '{RESET_EXPIRY_MINS}', '{RESET_TOKEN_EXPIRY_MINS}', '{LINK_EXPIRY}', '{WEB_SITE_URL}'],
            ['Chanda', 'Williams', getConfig('XMAS_YEAR', date('Y')), getConfig('DATE_GIFT_DEADLINE', 'TBD'), getConfig('DATE_SANTA_MATCH', 'TBD'), '%%PWLINK%%', $previewExpiryMins, $previewExpiryMins, '%%LINKEXPIRY%%', APP_URL],
            $editing['MESSAGE_BODY']
        )));
        $previewHtml = str_replace(
            ['%%PWLINK%%', '%%LINKEXPIRY%%'],
            ['<span class="preview-link">' . h(APP_URL . '/reset_password.php?token=•••••••••') . '</span> <span class="preview-chip">unique per recipient</span>',
             '<span class="js-link-expiry">' . h(formatExpiry($previewExpiryMins)) . '</span>'],
            $previewHtml
        );
        ?>
        <div class="preview-box">
            <div class="preview-label">Preview <span class="preview-note">(shown with placeholder values)</span></div>
            <div class="preview-body"><?= $previewHtml ?></div>
        </div>

        <div class="form-actions" style="margin-top:1rem;">
            <button type="submit" class="btn btn-success" id="sendSubmitBtn"
                    onclick="return confirmAndSend(this)">
                📤 Send Message
            </button>
            <?php if ($showSend): ?>
            <a href="<?= APP_URL ?>/admin/messages.php" class="btn btn-secondary" id="sendReturnBtn">↩ Return to List</a>
            <?php else: ?>
            <button type="button" class="btn btn-secondary" id="sendReturnBtn" onclick="toggleSendPanel()">↩ Return to Edit</button>
            <?php endif; ?>
        </div>
    </form>

    <!-- Sending overlay — shown while the POST is in flight -->
    <div id="sendingOverlay" style="display:none;">
        <div class="sending-spinner"></div>
        <div class="sending-title">Sending messages…</div>
        <div class="sending-sub" id="sendingSubText">Please wait — do not close or refresh this page.</div>
    </div>
</div>
<?php endif; ?>

<?php if (!$editing && !$addMode): ?>
<!-- ============================================================ -->
<!-- Templates Table                                               -->
<!-- ============================================================ -->
<div class="card card-accent-red">
    <div class="card-header-row">
        <div class="card-title" style="margin-bottom:0;">📋 Message Templates (<?= count($templates) ?>)</div>
        <div class="tpl-filters">
            <input type="text" id="tplSearch" placeholder="🔍 Search…" oninput="filterTemplates()" class="dash-search">
            <select id="tplRoleFilter" onchange="filterTemplates()" class="dash-search" style="min-width:160px;">
                <option value="">All roles</option>
                <?php foreach ($allRoles as $role): ?>
                <option value="<?= h($role['ROLE_ID']) ?>"><?= h($role['ROLE_NAME']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <?php if (empty($templates)): ?>
    <div class="empty-state">No templates yet. Click "➕ New Template" to create one.</div>
    <?php else: ?>
    <div id="tplNoResults" style="display:none;margin-top:1rem;" class="empty-state">No templates match your search.</div>
    <div class="table-wrap" style="margin-top:1rem;">
        <table id="tplTable">
            <thead>
                <tr>
                    <th>Template Name</th>
                    <th>Eligible Roles</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($templates as $tpl): ?>
                <?php $tplRoles = $templateRolesMap[$tpl['MESSAGE_ID']] ?? []; ?>
                <?php $searchData = strtolower($tpl['MESSAGE_NAME'] . ' ' . $tpl['MESSAGE_ID'] . ' ' . implode(' ', array_column($tplRoles, 'ROLE_NAME')) . ' ' . $tpl['MESSAGE_BODY']); ?>
                <?php $rowRoleIds = implode(',', array_column($tplRoles, 'ROLE_ID')); ?>
                <tr class="tpl-row <?= $editing && $editing['MESSAGE_ID'] === $tpl['MESSAGE_ID'] ? 'row-active' : '' ?>"
                    data-search="<?= h($searchData) ?>"
                    data-roles="<?= h($rowRoleIds) ?>">
                    <td>
                        <a href="?edit=<?= $tpl['MESSAGE_ID'] ?>" class="name-link">
                            <?= h($tpl['MESSAGE_NAME']) ?>
                        </a>
                    </td>
                    <td>
                        <?php if (empty($tplRoles)): ?>
                        <span class="muted">—</span>
                        <?php else: ?>
                        <div class="role-badge-list">
                            <?php foreach ($tplRoles as $r): ?>
                            <span class="badge badge-role-<?= h($r['ROLE_ID']) ?>"><?= h($r['ROLE_NAME']) ?></span>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="nowrap">
                        <?php if (empty($tpl['IS_INTERNAL'])): ?>
                        <a href="?edit=<?= $tpl['MESSAGE_ID'] ?>&show_send=1" class="btn btn-success btn-sm">
                            📤 Send
                        </a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php endif; ?>

<!-- ============================================================ -->
<!-- Send Log Toggle                                               -->
<!-- ============================================================ -->
<?php if (!$editing && !$addMode): ?>
<div id="logToggleRow" style="margin-bottom:1.25rem;">
    <a href="#" class="log-toggle-link" onclick="showLog(); return false;">
        📜 Show Send Log<?php if (!empty($logs)): ?> (<?= count($logs) ?>)<?php endif; ?>
    </a>
</div>

<!-- ============================================================ -->
<!-- Send Log                                                      -->
<!-- ============================================================ -->
<div class="card" id="logCard" style="display:none;">
    <div class="card-header-row">
        <div class="card-title" style="margin-bottom:0;">📜 Send Log (<?= count($logs) ?>)</div>
        <div style="display:flex; gap:0.6rem; align-items:center; flex-wrap:wrap;">
            <input type="text" id="logSearch" placeholder="🔍 Search log..." oninput="filterLog()" class="dash-search">
            <button type="button" class="btn btn-secondary btn-sm" onclick="hideLog()">✖ Hide</button>
            <button type="button" class="btn btn-danger btn-sm"
                    onclick="if(confirm('Clear the entire send log? This cannot be undone.')) document.getElementById('frmClearLog').submit()">
                🗑️ Clear Log
            </button>
        </div>
    </div>
    <form id="frmClearLog" method="POST" action="" style="display:none;">
        <input type="hidden" name="action" value="clear_log">
    </form>
    <?php if (empty($logs)): ?>
    <div class="empty-state" style="margin-top:1rem;">No messages have been sent yet.</div>
    <?php else: ?>
    <div class="table-wrap" style="margin-top:1rem;">
        <table>
            <thead>
                <tr>
                    <th>Sent At</th>
                    <th>Year</th>
                    <th>Template</th>
                    <th>Recipient</th>
                    <th>Channel</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                <tr class="log-row"
                    data-search="<?= strtolower(h($log['MESSAGE_NAME'] . ' ' . $log['FIRST_NAME'] . ' ' . $log['LAST_NAME'] . ' ' . $log['CHANNEL'] . ' ' . $log['STATUS'] . ' ' . ($log['XMAS_YEAR'] ?? ''))) ?>">
                    <td class="nowrap date-col"><?= date('M j, Y g:ia', strtotime($log['SENT_AT'])) ?></td>
                    <td class="year-col"><?= $log['XMAS_YEAR'] ? h($log['XMAS_YEAR']) : '<span class="muted">—</span>' ?></td>
                    <td><?= h($log['MESSAGE_NAME']) ?></td>
                    <td><?= h($log['FIRST_NAME']) ?> <?= h($log['LAST_NAME']) ?></td>
                    <td><span class="badge badge-channel"><?= h($log['CHANNEL']) ?></span></td>
                    <td><span class="badge <?= $log['STATUS'] === 'SENT' ? 'badge-active' : 'badge-inactive' ?>"><?= h($log['STATUS']) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="pagination-row" id="logPaginationRow" style="display:none;">
        <button class="btn btn-secondary btn-sm" id="logPrevBtn" onclick="changeLogPage(-1)">← Prev</button>
        <span class="page-info" id="logPageInfo"></span>
        <button class="btn btn-secondary btn-sm" id="logNextBtn" onclick="changeLogPage(1)">Next →</button>
        <button class="btn btn-secondary btn-sm" id="logViewAllBtn" onclick="toggleLogViewAll()">View All</button>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<style>
.page-header     { display:flex; align-items:center; justify-content:space-between; margin-bottom:1.25rem; }
.page-header .page-title { margin-bottom:0; }
.card-header-row { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:0.75rem; margin-bottom:0.5rem; }

.required { color:var(--red); }
.optional { color:var(--muted); font-weight:400; font-size:0.85rem; }
.muted    { color:var(--muted); }
.nowrap   { white-space:nowrap; }

.form-actions { display:flex; gap:0.75rem; margin-top:0.5rem; flex-wrap:wrap; align-items:center; }
.field-hint   { font-size:0.8rem; color:var(--muted); margin-top:0.3rem; }
.field-hint code { background:var(--inner); padding:0.1rem 0.35rem; border-radius:4px; font-size:0.82rem; color:var(--red); }

/* Role dynamic grid */
.role-grid { display:flex; flex-direction:column; gap:0.4rem; margin-top:0.3rem; margin-bottom:0.5rem; }
.role-grid-row {
    display:flex; align-items:center; gap:0.5rem;
    background:var(--card); border:1px solid var(--border); border-radius:8px;
    padding:0.35rem 0.5rem; border-left:4px solid var(--border);
    transition:border-color 0.15s;
}
.role-grid-row select {
    flex:0 0 190px; border:none; background:transparent; font-size:0.9rem;
    font-family:inherit; cursor:pointer; outline:none; color:var(--text); padding:0.15rem 0;
}
.role-desc {
    flex:1; font-size:0.8rem; color:var(--muted); font-style:italic;
    padding:0 0.5rem; line-height:1.35; border-left:1px solid var(--border); margin-left:0.25rem;
}
.role-grid-row .remove-role-btn {
    background:none; border:none; color:var(--muted); font-size:1rem; font-weight:700;
    cursor:pointer; padding:0 0.25rem; line-height:1; border-radius:4px;
    transition:color 0.15s, background 0.15s;
}
.role-grid-row .remove-role-btn:hover { color:var(--red); background:var(--inner); }
.btn-add-role {
    background:var(--inner); color:var(--text-mid); border:1px dashed var(--border);
    font-size:0.85rem; padding:0.3rem 0.8rem; border-radius:8px;
    cursor:pointer; transition:background 0.15s, border-color 0.15s;
}
.btn-add-role:hover  { background:var(--purch-bg); border-color:var(--gold); color:var(--text); }
.btn-add-role:disabled { opacity:0.45; cursor:not-allowed; }

/* Role row accent colors */
.role-grid-row[data-role="all_roles"]       { border-left-color:var(--muted); }
.role-grid-row[data-role="admin"]           { border-left-color:var(--red); }
.role-grid-row[data-role="secret_santa"]    { border-left-color:var(--gold-b); }
.role-grid-row[data-role="wishlist_only"]   { border-left-color:#6c3483; }
.role-grid-row[data-role="wishlist_gifter"] { border-left-color:var(--green); }

/* Send panel */
.send-card { position:relative; }

/* Sending overlay */
#sendingOverlay {
    position:absolute; inset:0;
    background:rgba(253,252,251,0.93);
    border-radius:inherit;
    display:flex; flex-direction:column;
    align-items:center; justify-content:center;
    gap:0.75rem; z-index:10;
    padding:2rem;
}
.sending-spinner {
    width:44px; height:44px;
    border:4px solid var(--border);
    border-top-color:var(--green);
    border-radius:50%;
    animation:spin 0.8s linear infinite;
}
@keyframes spin { to { transform:rotate(360deg); } }
.sending-title {
    font-size:1.1rem; font-weight:700; color:var(--green);
}
.sending-sub {
    font-size:0.88rem; color:var(--muted); text-align:center; max-width:320px;
}

.allowed-roles-notice {
    background:var(--purch-bg);
    border:1px solid var(--border);
    border-radius:6px 6px 0 0;
    padding:0.6rem 0.9rem;
    font-size:0.88rem;
    margin-bottom:0;
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:0.4rem;
}
.notice-hint { color:var(--muted); font-style:italic; }

.eligible-users-toggle {
    background:none; border:none; cursor:pointer;
    color:var(--red); font-size:0.82rem; font-weight:600;
    padding:0.1rem 0.4rem; border-radius:4px;
    transition:background 0.15s;
    margin-left:auto;
}
.eligible-users-toggle:hover { background:var(--inner); }

#eligibleUsersList {
    background:var(--purch-bg);
    border:1px solid var(--border);
    border-top:none;
    border-radius:0 0 6px 6px;
    padding:0.6rem 0.9rem;
    margin-bottom:1rem;
}
.eligible-users-grid {
    display:flex; flex-wrap:wrap; gap:0.35rem;
}
.eligible-user-chip {
    background:var(--card); border:1px solid var(--border);
    border-radius:20px; padding:0.2rem 0.65rem;
    font-size:0.82rem; color:var(--text-mid);
}

/* When list is hidden, give the notice normal bottom radius */
.allowed-roles-notice:last-of-type { border-radius:6px; margin-bottom:1rem; }

.user-multiselect {
    width:100%;
    border:1px solid var(--border);
    border-radius:8px;
    padding:0.35rem;
    font-size:0.9rem;
}

.send-bottom-row { margin-bottom:0.75rem; }

/* Internal checkbox */
.checkbox-label { display:flex; align-items:center; gap:0.5rem; font-weight:600; cursor:pointer; }
.checkbox-label input[type=checkbox] { width:1rem; height:1rem; cursor:pointer; accent-color:var(--red); }

/* Preview */
.preview-box   { background:var(--inner); border:1px solid var(--border); border-radius:8px; padding:1rem; margin-top:0.5rem; }
.preview-label { font-size:0.82rem; font-weight:700; color:var(--muted); margin-bottom:0.5rem; text-transform:uppercase; letter-spacing:0.04em; }
.preview-note  { font-weight:400; text-transform:none; font-style:italic; }
.preview-body  { font-size:0.95rem; color:var(--text); line-height:1.6; }
.preview-link  { color:var(--red); text-decoration:underline; word-break:break-all; }
.preview-chip  { display:inline-block; font-size:0.75rem; background:var(--card); border:1px solid var(--border); border-radius:20px; padding:0.05rem 0.55rem; color:var(--muted); }

/* Password link options */
.pw-link-box   { background:var(--inner); border:1px solid var(--border); border-left:4px solid var(--gold); border-radius:0; padding:0.8rem 1rem; margin-bottom:1rem; }
.pw-link-title { font-weight:700; color:var(--text); font-size:0.95rem; }
.pw-link-desc  { font-size:0.88rem; color:var(--text-mid); margin:0.3rem 0 0.6rem; }
.pw-link-row   { display:flex; gap:1rem; flex-wrap:wrap; }
.pw-link-row .form-group { margin-bottom:0.25rem; min-width:200px; }

/* Back link */
.back-link { display:inline-block; font-size:0.9rem; color:var(--red); text-decoration:none; font-weight:600; margin-bottom:0.6rem; }
.back-link:hover { text-decoration:underline; }

.log-toggle-link { font-size:0.9rem; color:var(--text-mid); text-decoration:none; font-weight:600; }
.log-toggle-link:hover { color:var(--red); text-decoration:underline; }

/* Message ID read-only display */
.message-id-display {
    display:inline-block;
    background:var(--inner);
    border:1px solid var(--border);
    border-radius:6px;
    padding:0.35rem 0.65rem;
    font-size:0.9rem;
    color:var(--text-mid);
    margin-top:0.2rem;
}
.message-id-display code {
    background:none;
    padding:0;
    font-size:inherit;
    color:var(--red);
    font-weight:600;
}

/* Table */
.name-link   { font-family:'Playfair Display',serif; font-weight:600; color:var(--red); text-decoration:none; font-size:15px; }
.name-link:hover { text-decoration:underline; }
.date-col    { font-size:0.82rem; color:var(--muted); white-space:nowrap; }
.empty-state { color:var(--muted); padding:1rem 0; }
.row-active td { background:var(--inner); }

/* Badges */
.badge          { display:inline-block; font-size:0.72rem; font-weight:700; padding:0.18rem 0.5rem; border-radius:20px; white-space:nowrap; }
.badge-channel  { background:var(--inner); color:var(--text-mid); }
.badge-active   { background:var(--purch-bg); color:var(--green); }
.badge-inactive { background:#f8d7da; color:#721c24; }

.role-badge-list { display:flex; flex-wrap:wrap; gap:0.3rem; }
.badge-role-all_roles       { background:var(--muted); color:#fff; font-style:italic; }
.badge-role-admin           { background:var(--red); color:#fff; }
.badge-role-secret_santa    { background:var(--gold-b); color:#fff; }
.badge-role-wishlist_only   { background:#6c3483; color:#fff; }
.badge-role-wishlist_gifter { background:var(--green); color:#fff; }

.btn-success { background:var(--green); color:#fff; }
.btn-success:hover { background:var(--green-b); }
.btn-danger  { background:var(--red); color:#fff; }
.btn-sm      { padding:0.3rem 0.7rem; font-size:0.85rem; }

/* Template filters */
.tpl-filters    { display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap; }

/* Log search + pagination */
.dash-search    { padding:0.4rem 0.75rem; border:1px solid var(--border); border-radius:8px; font-size:0.9rem; min-width:180px; }
.year-col       { font-size:0.85rem; color:var(--text-mid); white-space:nowrap; }
.pagination-row { display:flex; align-items:center; gap:0.6rem; padding:0.75rem 0 0.25rem; flex-wrap:wrap; }
.page-info      { font-size:0.88rem; color:var(--muted); min-width:100px; text-align:center; }
</style>

<script>
// ── Add form: auto-slug MESSAGE_ID from Template Name ────────
(function () {
    const nameInput = document.getElementById('message_name');
    const idInput   = document.getElementById('message_id');
    if (!nameInput || !idInput) return; // only runs on add form

    let userEditedId = idInput.value.length > 0; // pre-filled on validation error

    nameInput.addEventListener('input', function () {
        if (userEditedId) return;
        idInput.value = this.value
            .toUpperCase()
            .replace(/[^A-Z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .substring(0, 50);
    });

    idInput.addEventListener('input', function () {
        // Enforce format in real-time — uppercase only
        const pos = this.selectionStart;
        this.value = this.value.toUpperCase().replace(/[^A-Z0-9_]/g, '');
        this.setSelectionRange(pos, pos);
        userEditedId = this.value.length > 0;
    });

    idInput.addEventListener('blur', function () {
        // Trim trailing underscores on blur
        this.value = this.value.replace(/^_+|_+$/g, '');
    });
})();

// ── Shared role data ─────────────────────────────────────────
const ALL_ROLES  = <?= json_encode(array_values($allRoles)) ?>;
const ROLE_DESCS = <?= json_encode($roleDescs) ?>;
const ROLE_BY_ID = {};
ALL_ROLES.forEach(r => { ROLE_BY_ID[String(r.ROLE_ID)] = r; });

// ── Allowed Role grid ────────────────────────────────────────
function initAllowedRoleGrid(gridKey, preselected) {
    if (!preselected || preselected.length === 0) {
        addAllowedRoleRow(gridKey, '');
    } else {
        preselected.forEach(id => addAllowedRoleRow(gridKey, String(id)));
    }
}

function addAllowedRoleRow(gridKey, selectedValue) {
    selectedValue = selectedValue !== undefined ? String(selectedValue) : '';
    const grid = document.getElementById('roleGrid_' + gridKey);
    if (!grid) return;

    const row = document.createElement('div');
    row.className = 'role-grid-row';
    if (selectedValue && ROLE_BY_ID[selectedValue]) {
        row.dataset.role = ROLE_BY_ID[selectedValue].ROLE_ID;
    }

    const sel = document.createElement('select');
    sel.name = 'allowed_roles[]';
    sel.className = 'allowed-role-select';
    const ph = document.createElement('option');
    ph.value = ''; ph.textContent = '— Select a role —';
    sel.appendChild(ph);
    ALL_ROLES.forEach(role => {
        const opt = document.createElement('option');
        opt.value = role.ROLE_ID;
        opt.textContent = role.ROLE_NAME;
        if (String(role.ROLE_ID) === selectedValue) opt.selected = true;
        sel.appendChild(opt);
    });
    sel.addEventListener('change', function () {
        const role = ROLE_BY_ID[this.value];
        const key  = role ? role.ROLE_ID : '';
        row.dataset.role = key;
        descSpan.textContent = key && ROLE_DESCS[key] ? ROLE_DESCS[key] : '';
        refreshAllowedRoleDropdowns(gridKey);
        updateAllowedRoleBtn(gridKey);
    });

    const descSpan = document.createElement('span');
    descSpan.className = 'role-desc';
    const initRole = ROLE_BY_ID[selectedValue];
    descSpan.textContent = initRole && ROLE_DESCS[initRole.ROLE_ID]
        ? ROLE_DESCS[initRole.ROLE_ID] : '';

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button'; removeBtn.className = 'remove-role-btn';
    removeBtn.innerHTML = '&times;'; removeBtn.title = 'Remove';
    removeBtn.addEventListener('click', function () {
        row.remove();
        refreshAllowedRoleDropdowns(gridKey);
        updateAllowedRoleBtn(gridKey);
    });

    row.appendChild(sel); row.appendChild(descSpan); row.appendChild(removeBtn);
    grid.appendChild(row);
    refreshAllowedRoleDropdowns(gridKey);
    updateAllowedRoleBtn(gridKey);
}

function refreshAllowedRoleDropdowns(gridKey) {
    const grid = document.getElementById('roleGrid_' + gridKey);
    if (!grid) return;
    const selects = Array.from(grid.querySelectorAll('select.allowed-role-select'));
    const used = selects.map(s => s.value).filter(v => v !== '');
    selects.forEach(sel => {
        const cur = sel.value;
        Array.from(sel.options).forEach(opt => {
            if (!opt.value) return;
            opt.disabled = used.includes(opt.value) && opt.value !== cur;
        });
    });
}

function updateAllowedRoleBtn(gridKey) {
    const btn  = document.getElementById('addRoleBtn_' + gridKey);
    if (!btn) return;
    const grid = document.getElementById('roleGrid_' + gridKey);
    const used = Array.from(grid.querySelectorAll('select.allowed-role-select'))
        .map(s => s.value).filter(v => v !== '');
    btn.disabled = used.length >= ALL_ROLES.length;
}

// Strip blank selects before submit
document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function () {
        this.querySelectorAll('select.allowed-role-select').forEach(sel => {
            if (!sel.value) sel.disabled = true;
        });
    });
});

// Auto-open send panel when arriving via the Send button in the list
<?php if ($showSend): ?>
document.addEventListener('DOMContentLoaded', function () { toggleSendPanel(); });
<?php endif; ?>

// ---- Eligible users toggle ----
function toggleEligibleUsers() {
    const list = document.getElementById('eligibleUsersList');
    const btn  = document.querySelector('.eligible-users-toggle');
    if (!list) return;
    const open = list.style.display !== 'none';
    list.style.display = open ? 'none' : '';
    const notice = document.querySelector('.allowed-roles-notice');
    if (notice) {
        notice.style.borderRadius = open ? '6px 6px 0 0' : '6px';
        notice.style.marginBottom = open ? '0' : '1rem';
    }
    if (btn) {
        const count = btn.textContent.match(/\d+/)?.[0] ?? '';
        const label = count + (count === '1' ? ' eligible user' : ' eligible users');
        btn.textContent = open ? label + ' ▾' : label + ' ▴';
    }
}

// ---- Send targeting UI ----
function updateTargetUI() {
    const type  = document.getElementById('target_type')?.value;
    const panel = document.getElementById('individualPanel');
    if (panel) panel.style.display = type === 'individual' ? '' : 'none';
}

// ---- Send panel toggle ----
function updateLinkExpiryPreview() {
    const sel = document.getElementById('linkExpiry');
    if (!sel) return;
    const text = sel.options[sel.selectedIndex].text;
    document.querySelectorAll('.js-link-expiry').forEach(function (el) { el.textContent = text; });
}

function confirmAndSend(btn) {
    // Count recipients for context in the status message
    const targetType = document.getElementById('target_type');
    const isIndividual = targetType && targetType.value === 'individual';
    let recipientHint = 'all eligible users';
    if (isIndividual) {
        const multi = document.querySelector('select[name="target_users[]"]');
        const count = multi ? multi.selectedOptions.length : 0;
        if (count === 0) { alert('Please select at least one user.'); return false; }
        recipientHint = count + (count === 1 ? ' user' : ' users');
    }

    let confirmText = 'Send this message to ' + recipientHint + ' now?';
    const expirySel = document.getElementById('linkExpiry');
    if (expirySel) {
        const expiryText = expirySel.options[expirySel.selectedIndex].text;
        confirmText += '\n\nEach recipient will get a new password link valid for ' + expiryText +
                       '. Any older unused links for them will stop working.';
    }
    if (!confirm(confirmText)) return false;

    // Show the overlay
    const overlay = document.getElementById('sendingOverlay');
    const sub     = document.getElementById('sendingSubText');
    if (overlay) {
        sub.textContent = 'Sending to ' + recipientHint + ' — please wait, do not close or refresh this page.';
        overlay.style.display = 'flex';
    }

    // Disable buttons to prevent double-submit
    const submitBtn = document.getElementById('sendSubmitBtn');
    const returnBtn = document.getElementById('sendReturnBtn');
    if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = '⏳ Sending…'; }
    if (returnBtn) returnBtn.style.pointerEvents = 'none';

    // IMPORTANT: disabling the submit button inside its own onclick can silently cancel
    // the form submission in Chrome. Submit programmatically after a short delay instead.
    const form = btn.closest('form');
    setTimeout(function () { form.submit(); }, 50);

    return false; // prevent the button-click from submitting immediately
}

function toggleSendPanel() {
    const panel    = document.getElementById('sendPanel');
    const editCard = document.getElementById('editFormCard');
    const btn      = document.getElementById('showSendBtn');
    const visible  = panel.style.display !== 'none';
    panel.style.display    = visible ? 'none'  : 'block';
    editCard.style.display = visible ? 'block' : 'none';
    if (btn) btn.textContent = visible ? '📤 Send Message' : '📤 Hide Send Message';
}

function updateSendBtnVisibility() {
    const chk = document.getElementById('isInternalChk');
    const btn  = document.getElementById('showSendBtn');
    if (!chk || !btn) return;
    btn.style.display = chk.checked ? 'none' : '';
    // If the send panel is open and we mark as internal, close it
    if (chk.checked) {
        const panel = document.getElementById('sendPanel');
        const editCard = document.getElementById('editFormCard');
        if (panel && panel.style.display !== 'none') {
            panel.style.display    = 'none';
            editCard.style.display = 'block';
        }
    }
}

// ---- Template search + role filter ----
function filterTemplates() {
    const q      = document.getElementById('tplSearch').value.toLowerCase().trim();
    const roleId = document.getElementById('tplRoleFilter').value;
    const rows   = document.querySelectorAll('.tpl-row');
    let visible  = 0;
    rows.forEach(row => {
        const textMatch = !q || row.dataset.search.includes(q);
        const roleMatch = !roleId || row.dataset.roles.split(',').includes(roleId);
        const match = textMatch && roleMatch;
        row.style.display = match ? '' : 'none';
        if (match) visible++;
    });
    const noRes = document.getElementById('tplNoResults');
    const tbl   = document.getElementById('tplTable');
    if (noRes) noRes.style.display = visible === 0 ? '' : 'none';
    if (tbl)   tbl.style.display   = visible === 0 ? 'none' : '';
}

// ---- Log show/hide ----
function showLog() {
    document.getElementById('logToggleRow').style.display = 'none';
    document.getElementById('logCard').style.display = 'block';
    renderLog();
}
function hideLog() {
    document.getElementById('logToggleRow').style.display = '';
    document.getElementById('logCard').style.display = 'none';
}

// ---- Log pagination + search ----
const LOG_PAGE_SIZE = 25;
let logPage    = 1;
let logViewAll = false;

function getLogRows() {
    return Array.from(document.querySelectorAll('.log-row'));
}

function getFilteredLogRows() {
    const q = (document.getElementById('logSearch')?.value || '').toLowerCase().trim();
    return getLogRows().filter(row => !q || row.dataset.search.includes(q));
}

function renderLog() {
    const filtered   = getFilteredLogRows();
    const total      = filtered.length;
    const totalPages = Math.max(1, Math.ceil(total / LOG_PAGE_SIZE));
    logPage          = Math.max(1, Math.min(logPage, totalPages));

    getLogRows().forEach(r => r.style.display = 'none');
    const showRows = logViewAll
        ? filtered
        : filtered.slice((logPage - 1) * LOG_PAGE_SIZE, logPage * LOG_PAGE_SIZE);
    showRows.forEach(r => r.style.display = '');

    const paginationRow = document.getElementById('logPaginationRow');
    const pageInfo      = document.getElementById('logPageInfo');
    const prevBtn       = document.getElementById('logPrevBtn');
    const nextBtn       = document.getElementById('logNextBtn');
    const viewAllBtn    = document.getElementById('logViewAllBtn');
    if (!paginationRow) return;

    if (total > LOG_PAGE_SIZE || logViewAll) {
        paginationRow.style.display = '';
        if (logViewAll) {
            pageInfo.textContent   = 'Showing all ' + total;
            prevBtn.style.display  = 'none';
            nextBtn.style.display  = 'none';
            viewAllBtn.textContent = '← Paginate';
        } else {
            const start = Math.min((logPage - 1) * LOG_PAGE_SIZE + 1, total);
            const end   = Math.min(logPage * LOG_PAGE_SIZE, total);
            pageInfo.textContent   = total ? start + '–' + end + ' of ' + total : 'No results';
            prevBtn.style.display  = '';
            nextBtn.style.display  = '';
            prevBtn.disabled       = logPage <= 1;
            nextBtn.disabled       = logPage >= totalPages;
            viewAllBtn.textContent = 'View All';
        }
    } else {
        paginationRow.style.display = 'none';
    }
}

function filterLog()      { logPage = 1; renderLog(); }
function changeLogPage(d) { logPage += d; renderLog(); }
function toggleLogViewAll() { logViewAll = !logViewAll; logPage = 1; renderLog(); }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
