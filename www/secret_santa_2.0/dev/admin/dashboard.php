<?php
// ============================================================
// admin/dashboard.php
// Shows overview stats and gift count per user. Admin only.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
requireAdmin();

$pdo      = getDB();
$xmasYear = getConfig('XMAS_YEAR', date('Y'));

// -- Summary stats --
$totalUsers    = $pdo->query("
    SELECT COUNT(DISTINCT u.USER_ID) FROM SS_USERS u
    JOIN SS_USER_ROLES ur ON ur.USER_ID = u.USER_ID
    JOIN SS_ROLES r ON r.ROLE_ID = ur.ROLE_ID
    WHERE u.STATUS = 'ACTIVE' AND r.ROLE_ID = 'secret_santa'
")->fetchColumn();
$totalGiftsStmt = $pdo->prepare("
    SELECT COUNT(*) FROM SS_GIFTS g
    JOIN SS_USER_ROLES ur ON ur.USER_ID = g.USER_ID
    JOIN SS_ROLES r ON r.ROLE_ID = ur.ROLE_ID
    JOIN SS_USERS u ON u.USER_ID = g.USER_ID
    WHERE g.YEAR = ? AND r.ROLE_ID = 'secret_santa' AND u.STATUS = 'ACTIVE'
");
$totalGiftsStmt->execute([$xmasYear]);
$totalGifts    = $totalGiftsStmt->fetchColumn();
$matchesDone   = matchesGenerated();
$totalMatches  = $pdo->query("SELECT COUNT(*) FROM SS_MATCHES WHERE YEAR = " . (int)$xmasYear)->fetchColumn();

// -- Users with gift counts (secret_santa role only) --
$stmt = $pdo->prepare("
    SELECT
        u.USER_ID,
        u.FIRST_NAME,
        u.LAST_NAME,
        u.STATUS,
        COUNT(g.GIFT_ID) AS GIFT_COUNT
    FROM SS_USERS u
    JOIN SS_USER_ROLES ur ON ur.USER_ID = u.USER_ID
    JOIN SS_ROLES r ON r.ROLE_ID = ur.ROLE_ID
    LEFT JOIN SS_GIFTS g ON g.USER_ID = u.USER_ID AND g.YEAR = ?
    WHERE u.STATUS = 'ACTIVE' AND r.ROLE_ID = 'secret_santa'
    GROUP BY u.USER_ID, u.FIRST_NAME, u.LAST_NAME, u.STATUS
    ORDER BY GIFT_COUNT ASC, u.LAST_NAME ASC
");
$stmt->execute([$xmasYear]);
$userGifts = $stmt->fetchAll();

// -- Who has 0 gifts --
$noGifts = array_filter($userGifts, fn($u) => $u['GIFT_COUNT'] == 0);

// -- Average gifts per user --
$avgGifts = $totalUsers > 0 ? round($totalGifts / $totalUsers, 1) : 0;

require_once __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title">📊 Dashboard</h1>

<!-- Summary stat cards -->
<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-main"><span class="stat-icon">👥</span><span class="stat-value"><?= $totalUsers ?></span></div>
        <div class="stat-label">Participants</div>
    </div>
    <div class="stat-card <?= $matchesDone ? 'stat-card-green' : 'stat-card-gold' ?>">
        <div class="stat-main"><span class="stat-icon"><?= $matchesDone ? '✅' : '⏳' ?></span><span class="stat-value"><?= $matchesDone ? $totalMatches : '—' ?></span></div>
        <div class="stat-label"><?= $matchesDone ? 'Matches Made' : 'Matches Pending' ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-main"><span class="stat-icon">🎁</span><span class="stat-value"><?= $totalGifts ?></span></div>
        <div class="stat-label">Total Gifts Added</div>
    </div>
    <div class="stat-card">
        <div class="stat-main"><span class="stat-icon">📋</span><span class="stat-value"><?= $avgGifts ?></span></div>
        <div class="stat-label">Avg Gifts / User</div>
    </div>
</div>

<?php if (!empty($noGifts)): ?>
<!-- Warning: users with no gifts -->
<div class="alert alert-info" style="display:flex;align-items:center;gap:0.75rem;">
    <span style="font-size:1.3rem;">⚠️</span>
    <span>
        <strong><?= count($noGifts) ?> user<?= count($noGifts) !== 1 ? 's have' : ' has' ?> no gifts yet:</strong>
        <?= implode(', ', array_map(fn($u) => h($u['FIRST_NAME'] . ' ' . $u['LAST_NAME']), $noGifts)) ?>
    </span>
</div>
<?php endif; ?>

<!-- Per-user gift table -->
<div class="card card-accent-red">
    <div class="card-header-row">
        <div class="card-title" style="margin-bottom:0;">🎄 Gift List Status by User</div>
        <input type="text" id="dashSearch" placeholder="🔍 Search..." oninput="filterDash()" class="dash-search">
    </div>

    <div class="table-wrap" style="margin-top:1rem;">
        <table id="dashTable">
            <thead>
                <tr>
                    <th class="sortable" onclick="sortDash(0)">Name <span class="sort-icon">↕</span></th>
                    <th class="sortable" onclick="sortDash(1)">Gifts Added <span class="sort-icon">↕</span></th>
                    <th>Progress</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($userGifts as $user):

                    $pct = min(100, round($user['GIFT_COUNT'] / 5 * 100)); // 5 gifts = 100%
                    $barColor = $user['GIFT_COUNT'] == 0 ? '#8B2020' : ($user['GIFT_COUNT'] < 3 ? '#B5892A' : '#2A6B3C');
                ?>
                <tr data-name="<?= strtolower(h($user['FIRST_NAME'] . ' ' . $user['LAST_NAME'])) ?>">
                    <td>
                        <a href="<?= APP_URL ?>/admin/users.php?edit=<?= urlencode($user['USER_ID']) ?>&from=dashboard" class="user-name-link">
                            <?= h($user['FIRST_NAME']) ?> <?= h($user['LAST_NAME']) ?>
                        </a>
                        <div class="user-id-small"><?= h($user['USER_ID']) ?></div>
                    </td>
                    <td class="gift-count <?= $user['GIFT_COUNT'] == 0 ? 'count-zero' : '' ?>">
                        <?= $user['GIFT_COUNT'] ?>
                    </td>
                    <td>
                        <div class="progress-wrap">
                            <div class="progress-bar" style="width:<?= $pct ?>%;background:<?= $barColor ?>;"></div>
                        </div>
                        <div class="progress-label"><?= $user['GIFT_COUNT'] ?> gift<?= $user['GIFT_COUNT'] !== 1 ? 's' : '' ?></div>
                    </td>

                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>



<style>
/* Stat cards */
.stat-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; margin-bottom: 1.25rem; }
@media (max-width: 700px) { .stat-grid { grid-template-columns: repeat(2, 1fr); } }

.stat-card {
    background: var(--card);
    border-radius: var(--radius-sm);
    box-shadow: var(--shadow);
    padding: 0.5rem 0.9rem;
    text-align: center;
    border-top: 4px solid var(--red);
}
.stat-card-green { border-top-color: var(--green); }
.stat-card-gold  { border-top-color: var(--gold); }
.stat-main  { display: flex; align-items: center; justify-content: center; gap: 0.4rem; }
.stat-icon  { font-size: 1.2rem; }
.stat-value { font-size: 1.4rem; font-weight: 700; color: var(--text); line-height: 1; font-family: 'Playfair Display', serif; }
.stat-label { font-size: 0.78rem; color: var(--muted); margin-top: 0.15rem; }

/* Dashboard table */
.card-header-row { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem; }
.dash-search { padding: 0.4rem 0.75rem; border: 1px solid var(--border); border-radius: 8px; font-size: 0.9rem; min-width: 200px; }

.gift-count      { font-weight: 700; font-size: 1.05rem; }
.count-zero      { color: var(--red); }

.progress-wrap   { background: var(--inner); border-radius: 20px; height: 8px; width: 120px; overflow: hidden; }
.progress-bar    { height: 100%; border-radius: 20px; transition: width 0.3s; }
.progress-label  { font-size: 0.75rem; color: var(--muted); margin-top: 0.2rem; }

.badge          { display: inline-block; font-size: 0.75rem; font-weight: 700; padding: 0.2rem 0.55rem; border-radius: 20px; white-space: nowrap; }
.badge-admin    { background: var(--red); color: #fff; }
.badge-standard { background: var(--inner); color: var(--text-mid); }
.user-id-small  { font-size: 0.75rem; color: var(--muted); margin-top: 0.1rem; }
.user-name-link { font-weight: 600; color: var(--red); text-decoration: none; font-family: 'Playfair Display', serif; }
.user-name-link:hover { text-decoration: underline; }

th.sortable { cursor: pointer; user-select: none; white-space: nowrap; }
th.sortable:hover { background: var(--purch-bg); }
.sort-icon { font-size: 0.75rem; color: var(--muted); }
th.sort-asc .sort-icon::after  { content: " ▲"; color: var(--red); }
th.sort-desc .sort-icon::after { content: " ▼"; color: var(--red); }

.quick-links { display: flex; flex-wrap: wrap; gap: 0.65rem; }
</style>

<script>
let dashSortCol = -1, dashSortAsc = true;

function sortDash(col) {
    const tbody = document.querySelector('#dashTable tbody');
    const rows  = Array.from(tbody.querySelectorAll('tr'));
    if (dashSortCol === col) { dashSortAsc = !dashSortAsc; } else { dashSortCol = col; dashSortAsc = true; }

    document.querySelectorAll('#dashTable th.sortable').forEach((th, i) => {
        th.classList.remove('sort-asc', 'sort-desc');
        if (i === col) th.classList.add(dashSortAsc ? 'sort-asc' : 'sort-desc');
    });

    rows.sort((a, b) => {
        const aVal = a.cells[col]?.innerText.trim().toLowerCase() || '';
        const bVal = b.cells[col]?.innerText.trim().toLowerCase() || '';
        // Numeric sort for gift count column
        if (col === 1) return dashSortAsc ? parseFloat(aVal) - parseFloat(bVal) : parseFloat(bVal) - parseFloat(aVal);
        return dashSortAsc ? aVal.localeCompare(bVal) : bVal.localeCompare(aVal);
    });

    rows.forEach(r => tbody.appendChild(r));
}

function filterDash() {
    const q    = document.getElementById('dashSearch').value.toLowerCase();
    const rows = document.querySelectorAll('#dashTable tbody tr');
    rows.forEach(row => {
        row.style.display = !q || row.dataset.name.includes(q) ? '' : 'none';
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
