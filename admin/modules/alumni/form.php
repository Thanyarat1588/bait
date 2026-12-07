<?php
/**
 * BAIT Admin - add / edit one ศิษย์เก่าดีเด่น or บัณฑิตกิตติมศักดิ์ on a page of its own (form.php?kind=...&id=...).
 * Saved by AJAX (verifyCsrf → jsonSuccess / jsonError), then back to the list (index.php?kind=...).
 * Photo, ปีการศึกษา, name, degree, several positions, achievements, citation, news link, ceremony photos (max 12),
 * order, published, and (admin only) whether / when the person agreed to be published. No private data (birth date, address, ID number ...: PDPA).
 */
require_once dirname(dirname(dirname(__DIR__))) . '/includes/Database.php';
require_once dirname(dirname(dirname(__DIR__))) . '/includes/Auth.php';
require_once dirname(dirname(dirname(__DIR__))) . '/includes/helpers.php';

$auth = new Auth();
$auth->requireLogin();
$db    = Database::getInstance();
$kinds = alumniKinds();
const ALUMNI_MAX_PHOTOS = 12;
if (!hasAlumni()) { header('Location: index.php'); exit; }

$id       = (int)($_GET['id'] ?? $_POST['alumni_id'] ?? 0);
$existing = $id ? $db->fetchOne('SELECT * FROM alumni WHERE alumni_id = ?', [$id]) : null;
if ($id && !$existing) { header('Location: index.php'); exit; }
$kind = $existing['kind'] ?? ($_GET['kind'] ?? 'outstanding');
if (!isset($kinds[$kind])) $kind = 'outstanding';
$kindLabel = $kinds[$kind]['label'];
$listUrl   = 'index.php?kind=' . $kind;

/** $_FILES['photos'] (a multiple file input) as a list of single-file arrays. */
function alumniUploadedPhotos(): array {
    $f = $_FILES['photos'] ?? null;
    if (!$f || !is_array($f['name'])) return [];
    $out = [];
    foreach ($f['name'] as $i => $n) {
        if ($n === '' || $f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $n, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (postStr('action') !== 'save') jsonError('คำสั่งไม่ถูกต้อง');
    $fullName = trim(preg_replace('/\s+/u', ' ', postStr('full_name')));
    $year     = (int)postStr('award_year');
    $gradYear = (int)postStr('grad_year');
    $newsUrl  = trim(postStr('news_url'));
    if ($fullName === '') jsonError('กรุณากรอกชื่อ-นามสกุล');
    if ($year < 2400 || $year > 2700) jsonError('กรุณากรอกปีการศึกษาเป็น พ.ศ. เช่น ' . (date('Y') + 543));
    if ($gradYear && ($gradYear < 2400 || $gradYear > 2700)) jsonError('ปีการศึกษาที่จบต้องเป็น พ.ศ. 4 หลัก หรือเว้นว่าง');
    // consent to publish (admin only): ticked needs a real date, not in the future
    $consentGiven = postStr('consent_given') === '1';
    $consentDate  = postStr('consent_date');
    if ($consentGiven) {
        $cd = DateTime::createFromFormat('!Y-m-d', $consentDate);
        if (!$cd || $cd->format('Y-m-d') !== $consentDate) jsonError('กรุณาระบุวันที่ได้รับความยินยอม');
        if ($consentDate > date('Y-m-d')) jsonError('วันที่ได้รับความยินยอมต้องไม่เกินวันนี้');
    }
    if ($newsUrl !== '' && !isHttpUrl($newsUrl)) jsonError('ลิงก์ข่าวต้องขึ้นต้นด้วย http:// หรือ https://');

    // positions: [{position, organization}, ...] as JSON; empty rows are dropped
    $positions = [];
    foreach ((array)json_decode(postStr('positions', '[]'), true) as $row) {
        $pos = mb_substr(trim((string)($row['position'] ?? '')), 0, 255);
        $org = mb_substr(trim((string)($row['organization'] ?? '')), 0, 255);
        if ($pos === '' && $org === '') continue;
        if ($pos === '') jsonError('กรุณากรอกชื่อตำแหน่ง (มีหน่วยงานแต่ไม่มีตำแหน่ง)');
        $positions[] = [$pos, $org];
    }
    if (count($positions) > 10) jsonError('ใส่ตำแหน่งได้ไม่เกิน 10 รายการ');

    $data = [
        'kind'          => $kind,
        'award_year'    => $year,
        'grad_year'     => ($kind === 'outstanding' && $gradYear) ? $gradYear : null,
        'prefix'        => mb_substr(postStr('prefix'), 0, 100),
        'full_name'     => mb_substr($fullName, 0, 255),
        'degree'        => mb_substr(postStr('degree'), 0, 255),
        'major'         => mb_substr(postStr('major'), 0, 255),
        'award_title'   => mb_substr(postStr('award_title'), 0, 255),
        'achievements'  => postStr('achievements'),
        'citation'      => postStr('citation'),
        'news_url'      => $newsUrl !== '' ? $newsUrl : null,
        'consent_given' => $consentGiven ? 1 : 0,
        'consent_date'  => $consentGiven ? $consentDate : null,
        'display_order' => max(0, min(9999, (int)postStr('display_order'))),
        'is_active'     => postStr('is_active') === '1' ? 1 : 0,
    ];

    // main photo
    $image = $existing['image'] ?? null;
    if (!empty($_FILES['image']['name'])) {
        $up = uploadImage($_FILES['image'], 'alumni');
        if (!$up) jsonError('อัปโหลดรูปไม่สำเร็จ (รองรับ JPG, PNG, WEBP ไม่เกิน 5MB)');
        fileTrackNew($up);
        if ($image) fileQueueDelete($image);
        $image = $up;
    } elseif (postStr('remove_image') === '1' && $image) {
        fileQueueDelete($image);
        $image = null;
    }
    $data['image'] = $image;

    // ceremony photos: the ones ticked for removal go, new files are added after the rest
    $oldPhotos = $id ? $db->fetchAll('SELECT photo_id, image FROM alumni_photos WHERE alumni_id = ? ORDER BY sort_order, photo_id', [$id]) : [];
    $removeIds = array_map('intval', (array)json_decode(postStr('remove_photos', '[]'), true));
    $keep = [];
    foreach ($oldPhotos as $ph) {
        if (in_array((int)$ph['photo_id'], $removeIds, true)) fileQueueDelete($ph['image']);
        else $keep[] = $ph;
    }
    $newFiles = alumniUploadedPhotos();
    if (count($keep) + count($newFiles) > ALUMNI_MAX_PHOTOS) jsonError('ภาพพิธี/กิจกรรมใส่ได้ไม่เกิน ' . ALUMNI_MAX_PHOTOS . ' ภาพ');
    $newPhotos = [];
    foreach ($newFiles as $f) {
        $up = uploadImage($f, 'alumni');
        if (!$up) jsonError('อัปโหลดภาพ "' . $f['name'] . '" ไม่สำเร็จ (รองรับ JPG, PNG, WEBP ไม่เกิน 5MB)');
        fileTrackNew($up);
        $newPhotos[] = $up;
    }

    $db->beginTransaction();
    try {
        if ($id) $db->update('alumni', $data, 'alumni_id = ?', [$id]);
        else     $id = $db->insert('alumni', $data);
        $db->delete('alumni_positions', 'alumni_id = ?', [$id]);
        foreach ($positions as $i => [$pos, $org]) $db->insert('alumni_positions', ['alumni_id' => $id, 'position' => $pos, 'organization' => $org, 'sort_order' => $i]);
        $removeIds = array_filter($removeIds);
        if ($removeIds) $db->query('DELETE FROM alumni_photos WHERE alumni_id = ? AND photo_id IN (' . implode(',', $removeIds) . ')', [$id]);
        $n = count($keep);
        foreach ($newPhotos as $img) $db->insert('alumni_photos', ['alumni_id' => $id, 'image' => $img, 'sort_order' => $n++]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        fileRollbackChanges();
        throw $e;
    }
    fileCommitChanges();
    jsonSuccess(['redirect' => $listUrl], $existing ? 'บันทึกการแก้ไขแล้ว' : 'เพิ่ม' . $kindLabel . 'แล้ว');
}

$a = $existing ?: [
    'award_year' => (int)date('Y') + 543 - ((int)date('n') < 6 ? 1 : 0),   // ปีการศึกษา starts around June
    'grad_year' => null, 'prefix' => '', 'full_name' => '', 'degree' => '', 'major' => '', 'award_title' => '', 'image' => null,
    'achievements' => '', 'citation' => '', 'news_url' => '', 'consent_given' => 0, 'consent_date' => null, 'display_order' => 0, 'is_active' => 1,
];
$positions = $existing ? alumniAttachPositions([$existing])[0]['positions'] : [];
if (!$positions) $positions = [['position' => '', 'organization' => '']];
$photos = $existing ? $db->fetchAll('SELECT photo_id, image FROM alumni_photos WHERE alumni_id = ? ORDER BY sort_order, photo_id', [$id]) : [];

$pageTitle   = ($existing ? 'แก้ไข' : 'เพิ่ม') . $kindLabel;
$activeMenu  = 'alumni-' . $kind;
$breadcrumb  = [['label' => 'ศิษย์เก่า'], ['label' => $kindLabel, 'url' => BASE_URL . '/admin/modules/alumni/' . $listUrl], ['label' => $existing ? 'แก้ไข' : 'เพิ่ม']];
$pageActions = '';
$hidePageHeader = true;   // the page has its own heading (with the count / buttons)
include BASE_PATH . '/admin/layout/header.php';
$req = '<span style="color:var(--ne-danger)">*</span>';
?>
<style>
/* mobile first: one column; side-by-side fields and the photo beside its picker from 576px */
.al-form { max-width: 920px; }
.al-grid2 { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0 14px; }
@media (min-width: 576px) { .al-grid2 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.al-photo-pick { display: flex; flex-direction: column; gap: 12px; align-items: flex-start; }
@media (min-width: 576px) { .al-photo-pick { flex-direction: row; } }
.al-photo-pick > div:last-child { width: 100%; min-width: 0; }
.al-photo-prev { width: 140px; aspect-ratio: 4 / 5; flex: 0 0 auto; border-radius: 10px; background: #eef1f6 center top / cover no-repeat; border: 2px dashed var(--ne-line); display: flex; align-items: center; justify-content: center; color: var(--ne-slate); font-size: .8rem; text-align: center; }
.al-photo-prev.has-img { border-style: solid; }
.al-pos-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 8px; margin-bottom: 10px; padding-bottom: 10px; border-bottom: 1px dashed var(--ne-line); }
.al-pos-row .al-org { grid-column: 1; }
.al-pos-row button { grid-column: 2; grid-row: 1 / span 2; align-self: center; }
@media (min-width: 768px) {
  .al-pos-row { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; padding-bottom: 0; border-bottom: 0; }
  .al-pos-row .al-org { grid-column: auto; }
  .al-pos-row button { grid-column: auto; grid-row: auto; }
}
.al-gallery { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-bottom: 10px; }
@media (min-width: 576px) { .al-gallery { grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); } }
.al-gallery figure { position: relative; margin: 0; }
.al-gallery img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 8px; display: block; }
.al-gallery figure.is-removed img { opacity: .3; }
.al-gallery figure.is-removed::after { content: "จะเอาออก"; position: absolute; left: 0; right: 0; bottom: 6px; text-align: center; font-size: .72rem; font-weight: 700; color: #b42318; }
.al-gallery button { position: absolute; top: 4px; right: 4px; width: 32px; height: 32px; border-radius: 50%; border: 0; background: rgba(0,0,0,.65); color: #fff; font-size: 1.1rem; line-height: 1; }
.al-actions { display: flex; flex-direction: column-reverse; gap: 8px; margin: 4px 0 32px; }
.al-actions .ne-btn { justify-content: center; }
@media (min-width: 576px) { .al-actions { flex-direction: row; justify-content: flex-end; } }
.al-consent-check { display: flex; align-items: flex-start; gap: 10px; min-height: 44px; padding: 10px 12px; border: 1.5px solid var(--ne-line); border-radius: 10px; cursor: pointer; line-height: 1.5; }
.al-consent-check input { width: 20px; height: 20px; margin-top: 2px; flex: 0 0 auto; }
.al-consent-date { margin-top: 10px; }
.al-consent-date .ne-input { max-width: 220px; }
.al-form textarea.ne-input { min-height: 110px; resize: vertical; }
</style>
<div class="ne al-form">
  <div class="ne-topbar">
    <h1><?= e($pageTitle) ?></h1>
  </div>

  <form id="alForm" novalidate>
    <div class="ne-panel">
      <div class="ne-panel-head"><span>ข้อมูลหลัก</span></div>
      <div class="ne-panel-body">
        <div class="ne-field"><label for="alImage">ภาพบุคคล (แนวตั้ง 4:5 แสดงสวยที่สุด)</label>
          <div class="al-photo-pick">
            <div class="al-photo-prev<?= $a['image'] ? ' has-img' : '' ?>" id="alPrev"<?= $a['image'] ? ' style="background-image:url(\'' . e(UPLOAD_URL . '/' . $a['image']) . '\')"' : '' ?>><?= $a['image'] ? '' : 'ยังไม่มีรูป' ?></div>
            <div>
              <input type="file" class="ne-input" id="alImage" accept="image/jpeg,image/png,image/webp">
              <p class="ne-hint" style="margin:4px 0 0;">JPG / PNG / WEBP ไม่เกิน 5MB · ใบหน้าควรอยู่ส่วนบนของภาพ</p>
              <?php if ($a['image']): ?><label style="display:flex;align-items:center;gap:6px;margin-top:8px;font-size:.88rem;"><input type="checkbox" id="alRemove"> เอารูปเดิมออก</label><?php endif; ?>
            </div>
          </div>
        </div>
        <div class="al-grid2">
          <div class="ne-field"><label for="alYear"><?= e($kinds[$kind]['year_label']) ?> (พ.ศ.) <?= $req ?></label><input type="number" inputmode="numeric" class="ne-input" id="alYear" min="2400" max="2700" step="1" value="<?= (int)$a['award_year'] ?>"></div>
          <?php if ($kind === 'outstanding'): ?>
          <div class="ne-field"><label for="alGrad">ปีการศึกษาที่จบ (พ.ศ.)</label><input type="number" inputmode="numeric" class="ne-input" id="alGrad" min="2400" max="2700" step="1" placeholder="เช่น 2550" value="<?= $a['grad_year'] ? (int)$a['grad_year'] : '' ?>"></div>
          <?php endif; ?>
        </div>
        <div class="al-grid2">
          <div class="ne-field"><label for="alPrefix">คำนำหน้า / ยศ / ตำแหน่งทางวิชาการ</label><input type="text" class="ne-input" id="alPrefix" maxlength="100" placeholder="เช่น นาย, ดร., พลตำรวจตรี" value="<?= e($a['prefix']) ?>"></div>
          <div class="ne-field"><label for="alName">ชื่อ-นามสกุล <?= $req ?></label><input type="text" class="ne-input" id="alName" maxlength="255" value="<?= e($a['full_name']) ?>"></div>
        </div>
        <div class="ne-field"><label for="alDegree"><?= e($kinds[$kind]['degree_label']) ?></label><input type="text" class="ne-input" id="alDegree" maxlength="255" placeholder="<?= $kind === 'honorary' ? 'เช่น ปริญญาบริหารธุรกิจดุษฎีบัณฑิตกิตติมศักดิ์' : 'เช่น บริหารธุรกิจบัณฑิต (การตลาด)' ?>" value="<?= e($a['degree']) ?>"></div>
        <div class="al-grid2">
          <div class="ne-field"><label for="alMajor">สาขาวิชา</label><input type="text" class="ne-input" id="alMajor" maxlength="255" placeholder="เช่น สาขาวิชาการจัดการ" value="<?= e($a['major']) ?>"></div>
          <div class="ne-field"><label for="alAward"><?= $kind === 'honorary' ? 'ด้านที่ได้รับการยกย่อง' : 'รางวัล / ด้านที่ได้รับการยกย่อง' ?></label><input type="text" class="ne-input" id="alAward" maxlength="255" placeholder="<?= $kind === 'honorary' ? 'เช่น ด้านการบริหารธุรกิจ' : 'เช่น ด้านวิชาชีพ, ด้านบริการสังคม' ?>" value="<?= e($a['award_title']) ?>"></div>
        </div>
      </div>
    </div>

    <div class="ne-panel">
      <div class="ne-panel-head"><span>ตำแหน่งงาน</span></div>
      <div class="ne-panel-body">
        <p class="ne-hint" style="margin-top:0;">ใส่ได้หลายตำแหน่ง (ไม่เกิน 10) หน้าเว็บเรียงตามที่กรอก</p>
        <div id="alPositions">
          <?php foreach ($positions as $pos): ?>
          <div class="al-pos-row">
            <input type="text" class="ne-input al-pos" maxlength="255" placeholder="ตำแหน่ง เช่น ประธานกรรมการบริหาร" aria-label="ตำแหน่ง" value="<?= e($pos['position']) ?>">
            <input type="text" class="ne-input al-org" maxlength="255" placeholder="หน่วยงาน / องค์กร" aria-label="หน่วยงาน" value="<?= e($pos['organization']) ?>">
            <button type="button" class="ne-icon-btn ne-icon-delete" title="ลบตำแหน่งนี้" data-pos-remove><i class="bi bi-x-lg"></i></button>
          </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="ne-btn ne-btn-ghost ne-btn-sm" id="alAddPos"><i class="bi bi-plus-lg"></i>เพิ่มตำแหน่ง</button>
      </div>
    </div>

    <div class="ne-panel">
      <div class="ne-panel-head"><span>ผลงานและคำประกาศเกียรติคุณ</span></div>
      <div class="ne-panel-body">
        <div class="ne-field"><label for="alWorks">ผลงานเด่น / เกียรติประวัติ <span class="ne-hint" style="display:inline;">บรรทัดละ 1 รายการ</span></label><textarea class="ne-input" id="alWorks" rows="4"><?= e((string)$a['achievements']) ?></textarea></div>
        <div class="ne-field"><label for="alCitation">คำประกาศเกียรติคุณ</label><textarea class="ne-input" id="alCitation" rows="5"><?= e((string)$a['citation']) ?></textarea></div>
        <div class="ne-field" style="margin-bottom:0;"><label for="alNews">ลิงก์ข่าวที่เกี่ยวข้อง</label><input type="url" class="ne-input" id="alNews" maxlength="500" placeholder="https://..." value="<?= e((string)$a['news_url']) ?>"></div>
      </div>
    </div>

    <div class="ne-panel">
      <div class="ne-panel-head"><span>ภาพพิธี / กิจกรรม</span></div>
      <div class="ne-panel-body">
        <div class="al-gallery" id="alGallery">
          <?php foreach ($photos as $ph): ?>
          <figure data-photo-id="<?= (int)$ph['photo_id'] ?>"><img src="<?= UPLOAD_URL . '/' . e($ph['image']) ?>" alt=""><button type="button" title="เอาภาพนี้ออก / ยกเลิก" aria-label="เอาภาพนี้ออก">×</button></figure>
          <?php endforeach; ?>
        </div>
        <input type="file" class="ne-input" id="alPhotos" accept="image/jpeg,image/png,image/webp" multiple>
        <p class="ne-hint" style="margin:4px 0 0;">ไม่เกิน <?= ALUMNI_MAX_PHOTOS ?> ภาพ · เลือกได้หลายไฟล์พร้อมกัน · กด × บนภาพเดิมเพื่อเอาออก (เอาออกจริงเมื่อกดบันทึก)</p>
      </div>
    </div>

    <div class="ne-panel">
      <div class="ne-panel-head"><span>การแสดงผล</span></div>
      <div class="ne-panel-body">
        <div class="al-grid2">
          <div class="ne-field"><label for="alOrder">ลำดับในปีเดียวกัน (น้อยแสดงก่อน)</label><input type="number" inputmode="numeric" class="ne-input" id="alOrder" min="0" max="9999" step="1" value="<?= (int)$a['display_order'] ?>"></div>
          <div class="ne-field"><span class="ne-label" style="display:block;font-weight:600;margin-bottom:6px;">สถานะ</span><label style="display:flex;align-items:center;gap:8px;min-height:44px;"><input type="checkbox" id="alActive"<?= $a['is_active'] ? ' checked' : '' ?>> แสดงบนหน้าเว็บ</label></div>
        </div>
        <div class="ne-field al-consent">
          <span class="ne-label" style="display:block;font-weight:600;margin-bottom:6px;">ความยินยอมให้เผยแพร่ <span class="ne-hint" style="display:inline;font-weight:400;">เห็นเฉพาะผู้ดูแล ไม่แสดงบนหน้าเว็บ</span></span>
          <label class="al-consent-check"><input type="checkbox" id="alConsent"<?= $a['consent_given'] ? ' checked' : '' ?>> ได้รับความยินยอมจากเจ้าของข้อมูลให้เผยแพร่ชื่อและภาพแล้ว</label>
          <div class="al-consent-date" id="alConsentDateWrap"<?= $a['consent_given'] ? '' : ' hidden' ?>>
            <label for="alConsentDate">วันที่ได้รับความยินยอม <?= $req ?></label>
            <input type="date" class="ne-input" id="alConsentDate" max="<?= date('Y-m-d') ?>" value="<?= e((string)($a['consent_date'] ?? '')) ?>">
          </div>
        </div>
        <p class="ne-hint" style="margin:0;"><i class="bi bi-shield-check"></i> เก็บเฉพาะข้อมูลเพื่อการยกย่องเชิดชูเกียรติ ไม่ใส่วันเกิด ที่อยู่ เลขบัตรประชาชน เบอร์โทร หรือข้อมูลส่วนตัวอื่น (PDPA)</p>
      </div>
    </div>

    <div class="al-actions">
      <a class="ne-btn ne-btn-ghost" href="<?= e($listUrl) ?>">ยกเลิก</a>
      <button type="submit" class="ne-btn ne-btn-primary" id="alSave"><i class="bi bi-check-lg"></i>บันทึก</button>
    </div>
  </form>
</div>
<?php
$extraJs = '<script>
const csrf = ' . json_encode(csrfToken()) . ';
const AL_ID = ' . (int)$id . ', AL_MAX = ' . ALUMNI_MAX_PHOTOS . ', AL_KEPT = ' . count($photos) . ';
const q = (id) => document.getElementById(id);
let alRemovePhotos = [];
// consent: the date shows once ticked (today by default)
q("alConsent").addEventListener("change", function () {
  q("alConsentDateWrap").hidden = !this.checked;
  if (this.checked && !q("alConsentDate").value) q("alConsentDate").value = q("alConsentDate").max;
});
// main photo preview
q("alImage").addEventListener("change", function () {
  const f = this.files[0], p = q("alPrev"); if (!f) return;
  const r = new FileReader();
  r.onload = (e) => { p.style.backgroundImage = "url(\"" + e.target.result + "\")"; p.classList.add("has-img"); p.textContent = ""; if (q("alRemove")) q("alRemove").checked = false; };
  r.readAsDataURL(f);
});
// positions: add / remove rows
const posTpl = document.querySelector(".al-pos-row").cloneNode(true);
function bindPos(row) { row.querySelector("[data-pos-remove]").addEventListener("click", () => { if (document.querySelectorAll(".al-pos-row").length > 1) row.remove(); else row.querySelectorAll("input").forEach((i) => i.value = ""); }); }
document.querySelectorAll(".al-pos-row").forEach(bindPos);
q("alAddPos").addEventListener("click", () => {
  if (document.querySelectorAll(".al-pos-row").length >= 10) { showError("ใส่ตำแหน่งได้ไม่เกิน 10 รายการ"); return; }
  const row = posTpl.cloneNode(true); row.querySelectorAll("input").forEach((i) => i.value = ""); bindPos(row); q("alPositions").appendChild(row); row.querySelector("input").focus();
});
// ceremony photos: × toggles "to be removed"
document.querySelectorAll("#alGallery figure").forEach((f) => f.querySelector("button").addEventListener("click", () => {
  const id = +f.dataset.photoId, i = alRemovePhotos.indexOf(id);
  if (i < 0) alRemovePhotos.push(id); else alRemovePhotos.splice(i, 1);
  f.classList.toggle("is-removed", i < 0);
}));
q("alForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const btn = q("alSave"); if (btn.disabled) return;
  if (!q("alName").value.trim()) { showError("กรุณากรอกชื่อ-นามสกุล"); q("alName").focus(); return; }
  const y = parseInt(q("alYear").value, 10);
  if (!(y >= 2400 && y <= 2700)) { showError("กรุณากรอกปีการศึกษาเป็น พ.ศ. 4 หลัก"); q("alYear").focus(); return; }
  if (q("alConsent").checked && !q("alConsentDate").value) { showError("กรุณาระบุวันที่ได้รับความยินยอม"); q("alConsentDate").focus(); return; }
  if (AL_KEPT - alRemovePhotos.length + q("alPhotos").files.length > AL_MAX) { showError("ภาพพิธี/กิจกรรมใส่ได้ไม่เกิน " + AL_MAX + " ภาพ"); return; }
  const fd = new FormData();
  fd.append("action", "save"); fd.append("csrf_token", csrf); fd.append("alumni_id", AL_ID);
  [["award_year", "alYear"], ["prefix", "alPrefix"], ["full_name", "alName"], ["degree", "alDegree"], ["major", "alMajor"], ["award_title", "alAward"],
   ["achievements", "alWorks"], ["citation", "alCitation"], ["news_url", "alNews"], ["display_order", "alOrder"]].forEach(([k, el]) => fd.append(k, q(el).value));
  if (q("alGrad")) fd.append("grad_year", q("alGrad").value);
  fd.append("is_active", q("alActive").checked ? "1" : "0");
  fd.append("consent_given", q("alConsent").checked ? "1" : "0"); fd.append("consent_date", q("alConsentDate").value);
  fd.append("positions", JSON.stringify(Array.from(document.querySelectorAll(".al-pos-row")).map((r) => ({ position: r.querySelector(".al-pos").value, organization: r.querySelector(".al-org").value }))));
  fd.append("remove_photos", JSON.stringify(alRemovePhotos));
  if (q("alImage").files[0]) fd.append("image", q("alImage").files[0]); else if (q("alRemove") && q("alRemove").checked) fd.append("remove_image", "1");
  Array.from(q("alPhotos").files).forEach((f) => fd.append("photos[]", f));
  btn.disabled = true;
  try {
    const r = await axios.post(location.href, fd);
    if (r.data.status === "success") { showSuccess(r.data.message); setTimeout(() => { location.href = r.data.data && r.data.data.redirect ? r.data.data.redirect : "index.php"; }, 900); }
    else btn.disabled = false;   // the message was already shown by the axios interceptor (admin/layout/footer.php)
  } catch (err) { btn.disabled = false; throw err; }
});
</script>';
include BASE_PATH . '/admin/layout/footer.php';
