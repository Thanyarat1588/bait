<?php
/**
 * BAIT Admin - ศิษย์เก่า list: ศิษย์เก่าดีเด่น (?kind=outstanding) / บัณฑิตกิตติมศักดิ์ (?kind=honorary), one sidebar item each.
 * Grouped by ปีการศึกษา (the public page shows the newest year as big cards, earlier years as a gallery).
 * Add / edit is its own page (form.php); here: show / hide and delete.
 * Public pages: alumni.php?type=..., alumni-detail.php?id=... Needs database/migration_alumni.sql.
 */
require_once dirname(dirname(dirname(__DIR__))) . '/includes/Database.php';
require_once dirname(dirname(dirname(__DIR__))) . '/includes/Auth.php';
require_once dirname(dirname(dirname(__DIR__))) . '/includes/helpers.php';

$auth = new Auth();
$auth->requireLogin();
$db    = Database::getInstance();
$ready = hasAlumni();
$kinds = alumniKinds();
$kind  = $_GET['kind'] ?? 'outstanding';
if (!isset($kinds[$kind])) $kind = 'outstanding';
$kindLabel = $kinds[$kind]['label'];

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = postStr('action');
    $id     = (int)postStr('alumni_id');

    if ($action === 'toggle') {
        if (!$db->fetchOne('SELECT 1 FROM alumni WHERE alumni_id = ?', [$id])) jsonError('ไม่พบรายชื่อนี้ กรุณาโหลดหน้าใหม่');
        $db->query('UPDATE alumni SET is_active = 1 - is_active WHERE alumni_id = ?', [$id]);
        jsonSuccess([], 'เปลี่ยนสถานะการแสดงผลแล้ว');
    }

    if ($action === 'delete') {
        $a = $db->fetchOne('SELECT image FROM alumni WHERE alumni_id = ?', [$id]);
        if (!$a) jsonError('ไม่พบรายชื่อนี้ อาจถูกลบไปแล้ว กรุณาโหลดหน้าใหม่');
        $photos = $db->fetchAll('SELECT image FROM alumni_photos WHERE alumni_id = ?', [$id]);
        $db->delete('alumni', 'alumni_id = ?', [$id]);   // positions and photos rows go with it (ON DELETE CASCADE)
        fileQueueDelete($a['image']);
        foreach ($photos as $ph) fileQueueDelete($ph['image']);
        fileCommitChanges();
        jsonSuccess([], 'ลบแล้ว');
    }
    jsonError('คำสั่งไม่ถูกต้อง');
}

$people = $ready ? alumniList($kind, false) : [];
$photoCount = [];
if ($people) {
    foreach ($db->fetchAll('SELECT alumni_id, COUNT(*) n FROM alumni_photos WHERE alumni_id IN (' . implode(',', array_map(fn($p) => (int)$p['alumni_id'], $people)) . ') GROUP BY alumni_id') as $r)
        $photoCount[(int)$r['alumni_id']] = (int)$r['n'];
}
$noConsent = count(array_filter($people, fn($p) => !$p['consent_given']));
$byYear = [];
foreach ($people as $p) $byYear[(int)$p['award_year']][] = $p;

$pageTitle   = $kindLabel;
$activeMenu  = 'alumni-' . $kind;
$breadcrumb  = [['label' => 'ศิษย์เก่า'], ['label' => $kindLabel]];
$pageActions = '';
$hidePageHeader = true;   // the page has its own heading (with the count / buttons)
include BASE_PATH . '/admin/layout/header.php';
?>
<style>
/* mobile first: the action buttons sit on their own row under the name; beside it from 576px */
.al-top-actions { display: flex; flex-wrap: wrap; gap: 8px; width: 100%; }
.al-top-actions .ne-btn { flex: 1 1 auto; justify-content: center; }
@media (min-width: 576px) { .al-top-actions { width: auto; margin-left: auto; } .al-top-actions .ne-btn { flex: 0 0 auto; } }
.al-year { font-weight: 700; color: var(--ne-blue); margin: 4px 0 8px; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; }
.al-list { display: flex; flex-direction: column; gap: 8px; margin-bottom: 20px; }
.al-item { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 10px 12px; align-items: center; padding: 10px 12px; border: 1px solid var(--ne-line); border-radius: 12px; background: #fff; }
.al-item.is-off { background: #fafafa; }
.al-item.is-off img, .al-item.is-off .al-main { opacity: .6; }
.al-item img, .al-item .al-ini { width: 48px; height: 60px; border-radius: 8px; object-fit: cover; object-position: center top; }
.al-item .al-ini { background: var(--ne-blue); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; }
.al-main { min-width: 0; }
.al-name { font-weight: 600; overflow-wrap: anywhere; }
.al-sub { font-size: .8rem; color: var(--ne-slate); overflow-wrap: anywhere; }
.al-tag { display: inline-block; font-size: .7rem; border-radius: 4px; padding: 1px 6px; margin-left: 4px; background: #fdecec; color: #b42318; white-space: nowrap; }
.al-tag.warn { background: #fff4e5; color: #9a5b00; }
.al-consent-ok { color: #1a7f4b; }
.al-alert { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; margin-bottom: 14px; border-radius: 10px; background: #fff4e5; color: #7a4800; font-size: .88rem; line-height: 1.5; }
.al-item .ne-actions { grid-column: 1 / -1; display: flex; gap: 6px; justify-content: flex-end; padding-top: 8px; border-top: 1px dashed var(--ne-line); }
.al-item .ne-icon-btn { width: 40px; height: 40px; }
@media (min-width: 576px) {
  .al-item { grid-template-columns: auto minmax(0, 1fr) auto; }
  .al-item .ne-actions { grid-column: auto; padding-top: 0; border-top: 0; }
}
</style>
<div class="ne">
  <div class="ne-topbar" style="flex-wrap:wrap;gap:10px;">
    <h1><?= e($kindLabel) ?> <span class="ne-count"><?= count($people) ?> ท่าน</span></h1>
    <?php if ($ready): ?>
    <div class="al-top-actions">
      <a class="ne-btn ne-btn-ghost" href="<?= BASE_URL ?>/alumni.php?type=<?= e($kind) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i>ดูหน้าเว็บ</a>
      <a class="ne-btn ne-btn-primary" href="form.php?kind=<?= e($kind) ?>"><i class="bi bi-plus-lg"></i>เพิ่ม<?= e($kindLabel) ?></a>
    </div>
    <?php endif; ?>
  </div>

  <?php if (!$ready): ?>
  <div class="ne-panel"><div class="ne-panel-body"><p class="ne-hint" style="margin:0;color:#b45309;font-weight:600;">ยังใช้งานไม่ได้: ต้องรันไฟล์ <code>database/migration_alumni.sql</code> ใน phpMyAdmin (แท็บ SQL) หนึ่งครั้งก่อน</p></div></div>
  <?php else: ?>
  <div class="ne-panel">
    <div class="ne-panel-head"><span>รายชื่อ แยกตามปีการศึกษา</span></div>
    <div class="ne-panel-body">
      <p class="ne-hint" style="margin-top:0;">หน้าเว็บแสดงปีการศึกษาล่าสุดเป็นการ์ดรูปใหญ่ด้านบน ปีก่อนหน้าแสดงเป็นแกลเลอรีด้านล่าง · ในแต่ละปีเรียงตาม "ลำดับ" (น้อยแสดงก่อน)</p>
      <?php if ($noConsent): ?>
      <div class="al-alert" role="status"><i class="bi bi-exclamation-triangle-fill"></i><span>มี <b><?= $noConsent ?> ท่าน</b> ที่ยังไม่ได้ติ๊กว่าได้รับความยินยอมให้เผยแพร่ชื่อและภาพ — ตรวจสอบและบันทึกในหน้าแก้ไขก่อนเผยแพร่ (PDPA)</span></div>
      <?php endif; ?>
      <?php if (!$people): ?>
      <div class="ne-empty"><i class="bi bi-award"></i>ยังไม่มีรายชื่อ — กด "เพิ่ม<?= e($kindLabel) ?>"</div>
      <?php else: foreach ($byYear as $y => $list): ?>
      <div class="al-year">ปีการศึกษา <?= (int)$y ?> <span class="ne-badge ne-badge-count"><?= count($list) ?> ท่าน</span><?= $y === array_key_first($byYear) ? ' <span class="ne-badge ne-badge-published">ปีล่าสุด · การ์ดใหญ่</span>' : '' ?></div>
      <div class="al-list">
        <?php foreach ($list as $p): $nm = trim($p['prefix'] . $p['full_name']); $ini = mb_substr(preg_replace('/^(นาย|นางสาว|นาง|ดร\.|ผศ\.|รศ\.|ศ\.)+/u', '', $p['full_name']), 0, 1, 'UTF-8'); ?>
        <div class="al-item<?= $p['is_active'] ? '' : ' is-off' ?>">
          <?php if ($p['image']): ?><img src="<?= UPLOAD_URL . '/' . e($p['image']) ?>" alt=""><?php else: ?><span class="al-ini" aria-hidden="true"><?= e($ini) ?></span><?php endif; ?>
          <div class="al-main">
            <div class="al-name"><?= e($nm) ?><?php if (!$p['is_active']): ?><span class="al-tag">ซ่อนอยู่</span><?php endif; ?><?php if (!$p['consent_given']): ?><span class="al-tag warn">ยังไม่ยืนยันความยินยอม</span><?php endif; ?></div>
            <?php if ($p['degree'] !== ''): ?><div class="al-sub"><?= e($p['degree']) ?></div><?php endif; ?>
            <?php if ($p['positions']): ?><div class="al-sub"><?= e($p['positions'][0]['position'] . ($p['positions'][0]['organization'] !== '' ? ' · ' . $p['positions'][0]['organization'] : '')) ?><?= count($p['positions']) > 1 ? ' (+' . (count($p['positions']) - 1) . ' ตำแหน่ง)' : '' ?></div><?php endif; ?>
            <small class="al-sub">ลำดับ <?= (int)$p['display_order'] ?> · ภาพพิธี <?= $photoCount[(int)$p['alumni_id']] ?? 0 ?> ภาพ<?php if ($p['consent_given']): ?> · <span class="al-consent-ok"><i class="bi bi-shield-check"></i> ยินยอมแล้ว<?= $p['consent_date'] ? ' ' . e(thaiDate($p['consent_date'])) : '' ?></span><?php endif; ?></small>
          </div>
          <div class="ne-actions">
            <a class="ne-icon-btn ne-icon-view" title="ดูหน้าเว็บ" aria-label="ดูหน้าเว็บ" href="<?= BASE_URL ?>/alumni-detail.php?id=<?= (int)$p['alumni_id'] ?>" target="_blank" rel="noopener"><i class="bi bi-eye"></i></a>
            <button type="button" class="ne-icon-btn" title="<?= $p['is_active'] ? 'ซ่อนจากหน้าเว็บ' : 'แสดงบนหน้าเว็บ' ?>" aria-label="<?= $p['is_active'] ? 'ซ่อนจากหน้าเว็บ' : 'แสดงบนหน้าเว็บ' ?>" onclick="toggleRow(<?= (int)$p['alumni_id'] ?>)"><i class="bi <?= $p['is_active'] ? 'bi-toggle-on' : 'bi-toggle-off' ?>"></i></button>
            <a class="ne-icon-btn ne-icon-edit" title="แก้ไข" aria-label="แก้ไข" href="form.php?id=<?= (int)$p['alumni_id'] ?>"><i class="bi bi-pencil"></i></a>
            <button type="button" class="ne-icon-btn ne-icon-delete" title="ลบ" aria-label="ลบ" onclick="delRow(<?= (int)$p['alumni_id'] ?>, <?= e(json_encode($nm, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)"><i class="bi bi-trash"></i></button>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php
$extraJs = '<script>
const csrf = ' . json_encode(csrfToken()) . ';
async function toggleRow(id) {
  const fd = new FormData(); fd.append("action", "toggle"); fd.append("alumni_id", id); fd.append("csrf_token", csrf);
  const r = await axios.post("", fd);
  if (r.data.status === "success") location.reload();
}
async function delRow(id, name) {
  const c = await Swal.fire({ title: "ลบรายชื่อนี้?", text: name + " — ลบพร้อมรูปและภาพพิธีทั้งหมด กู้คืนไม่ได้", icon: "warning", showCancelButton: true, confirmButtonColor: "#c1443d", confirmButtonText: "ลบ", cancelButtonText: "ยกเลิก" });
  if (!c.isConfirmed) return;
  const fd = new FormData(); fd.append("action", "delete"); fd.append("alumni_id", id); fd.append("csrf_token", csrf);
  const r = await axios.post("", fd);
  if (r.data.status === "success") { showSuccess(r.data.message); setTimeout(() => location.reload(), 1000); }
}
</script>';
include BASE_PATH . '/admin/layout/footer.php';
