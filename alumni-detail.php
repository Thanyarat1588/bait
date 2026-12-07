<?php
/**
 * BAIT - One ศิษย์เก่าดีเด่น / บัณฑิตกิตติมศักดิ์ (alumni-detail.php?id=N), opened from a card on alumni.php.
 * Hero: framed portrait beside the title pill, name, degree, every position and a compact ข้อมูลทั่วไป strip
 * (stacked on phones). Then ผลงาน / คำประกาศเกียรติคุณ / ภาพพิธี (a section with nothing in it is left out, together with its link in the section bar);
 * print-to-PDF and share buttons at the bottom. The admin-only consent tick / date are never read here.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/components.php';

$db   = Database::getInstance();
$lang = currentLang();
if (!in_array($lang, ['th', 'en'])) $lang = 'th';
$_SESSION['lang'] = $lang;
$t = fn(string $s) => $lang === 'en' ? translateText($s, 'en') : $s;

$id = (int)($_GET['id'] ?? 0);
$al  = ($id && hasAlumni()) ? $db->fetchOne(
    'SELECT alumni_id, kind, award_year, grad_year, prefix, full_name, degree, major, award_title, image, achievements, citation, news_url
     FROM alumni WHERE alumni_id = ? AND is_active = 1', [$id]) : false;
$kinds = alumniKinds();
if (!$al || !isset($kinds[$al['kind']])) {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}
$al      = alumniAttachPositions([$al])[0];
$kind   = $kinds[$al['kind']];
$photos = $db->fetchAll('SELECT image FROM alumni_photos WHERE alumni_id = ? ORDER BY sort_order, photo_id', [$id]);
$works  = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$al['achievements']))));
$citation = trim((string)$al['citation']);
$name   = trim($al['prefix'] . $al['full_name']);
$listUrl = BASE_URL . '/alumni.php?type=' . $al['kind'] . '&lang=' . $lang;

trackPageView($_SERVER['REQUEST_URI'], $name . ' | ' . $kind['label']);
$pageTitle = $name . ' | ' . $t($kind['label']);
$metaDesc  = $name . ' — ' . $t($kind['label'] . ' ประจำปีการศึกษา') . ' ' . (int)$al['award_year']
           . ($al['degree'] !== '' ? ' · ' . $t($al['degree']) : '');
$ogImage   = $al['image'] ?: null;
$shareLink = BASE_URL_ABSOLUTE . '/alumni-detail.php?id=' . $id . '&lang=' . $lang;
$canonicalUrl  = $shareLink;
$activePage    = 'alumni';
$activeSubPage = 'alumni-' . $al['kind'];
include __DIR__ . '/layout/header.php';

$breadcrumbItems = [
    ['label' => $t('หน้าหลัก'), 'url' => BASE_URL . '/'],
    ['label' => $t($kind['label']), 'url' => $listUrl],
    ['label' => $name],
];
$facts = [[$t($kind['year_label']), (string)(int)$al['award_year']]];
if ($al['kind'] === 'outstanding' && $al['grad_year']) $facts[] = [$t('ปีการศึกษาที่จบ'), (string)(int)$al['grad_year']];
if ($al['award_title'] !== '') $facts[] = [$t('รางวัล / ด้านที่ได้รับการยกย่อง'), $t($al['award_title'])];
// (degree, major and positions are shown under the name already, so the strip leaves them out)
$sections = [];
if ($works)    $sections['al-works'] = $t('ผลงาน');
if ($citation !== '') $sections['al-citation'] = $t('คำประกาศเกียรติคุณ');
if ($photos)   $sections['al-photos'] = $t('ภาพพิธี / กิจกรรม');
$initial = mb_substr(preg_replace('/^(นาย|นางสาว|นาง|ดร\.|ผศ\.|รศ\.|ศ\.)+/u', '', $al['full_name']), 0, 1, 'UTF-8');
?>

<section class="alumni-hero">
  <div class="container">
    <?= breadcrumb($breadcrumbItems) ?>
    <div class="alumni-hero__grid">
      <div class="alumni-frame">
        <?php if ($al['image']): ?>
        <img src="<?= UPLOAD_URL . '/' . e($al['image']) ?>" alt="<?= e($name) ?>"<?= imgSizeAttrs($al['image']) ?>>
        <?php else: ?>
        <span class="alumni-noimg" aria-hidden="true"><?= e($initial) ?></span>
        <?php endif; ?>
      </div>
      <div class="alumni-hero__info">
        <span class="alumni-pill"><?= icon('star', 'icon-sm') ?> <?= $t($kind['label'] . ' ประจำปีการศึกษา') ?> <?= (int)$al['award_year'] ?></span>
        <h1><?= e($name) ?></h1>
        <?php if ($al['degree'] !== ''): ?><p class="alumni-hero__degree"><?= e($t($al['degree'])) ?></p><?php endif; ?>
        <p class="alumni-hero__sub"><?= e(implode(' · ', array_filter([$al['major'] !== '' ? $t($al['major']) : '', $t('คณะบริหารธุรกิจและเทคโนโลยีสารสนเทศ')]))) ?></p>
        <?php if ($al['positions']): ?>
        <ul class="alumni-positions">
          <?php foreach ($al['positions'] as $pos): ?>
          <li><span><?= e($t($pos['position'])) ?><?php if ($pos['organization'] !== ''): ?><small><?= e($t($pos['organization'])) ?></small><?php endif; ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <section class="alumni-facts-strip" aria-labelledby="alFactsHead">
          <h2 id="alFactsHead" class="visually-hidden"><?= $t('ข้อมูลทั่วไป') ?></h2>
          <dl class="alumni-facts">
            <?php foreach ($facts as [$k, $v]): ?>
            <div class="alumni-fact"><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd></div>
            <?php endforeach; ?>
          </dl>
        </section>
      </div>
    </div>
  </div>
</section>

<?php if (count($sections) > 1): ?>
<nav class="alumni-tabs" aria-label="<?= $t('หัวข้อ') ?>">
  <div class="container">
    <?php foreach ($sections as $sid => $label): ?><a href="#<?= $sid ?>"><?= e($label) ?></a><?php endforeach; ?>
  </div>
</nav>
<?php endif; ?>

<div class="container">
  <?php if ($works): ?>
  <section class="alumni-sec" id="al-works">
    <h2><?= $t('ผลงานดีเด่นและเกียรติประวัติ') ?></h2>
    <ul class="alumni-works">
      <?php foreach ($works as $w): ?><li><?= icon('award', 'icon-sm') ?><span><?= e($t($w)) ?></span></li><?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php if ($citation !== ''): ?>
  <section class="alumni-sec" id="al-citation">
    <h2><?= $t('คำประกาศเกียรติคุณ') ?></h2>
    <blockquote class="alumni-citation"><?= nl2br(e($t($citation))) ?></blockquote>
  </section>
  <?php endif; ?>

  <?php if ($photos): ?>
  <section class="alumni-sec" id="al-photos">
    <h2><?= $t('ภาพพิธี / กิจกรรม') ?></h2>
    <div class="alumni-photos">
      <?php foreach ($photos as $i => $ph): ?>
      <button type="button" class="alumni-photo" data-zoom="<?= UPLOAD_URL . '/' . e($ph['image']) ?>" aria-label="<?= $t('ดูภาพขนาดใหญ่') ?> <?= $i + 1 ?>">
        <img src="<?= UPLOAD_URL . '/' . e($ph['image']) ?>" alt="<?= e($name) ?> — <?= $t('ภาพที่') ?> <?= $i + 1 ?>" loading="lazy"<?= imgSizeAttrs($ph['image']) ?>>
      </button>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!empty($al['news_url']) && isHttpUrl($al['news_url'])): ?>
  <p class="alumni-news"><a href="<?= e($al['news_url']) ?>" target="_blank" rel="noopener"><?= icon('newspaper', 'icon-sm') ?> <?= $t('อ่านข่าวที่เกี่ยวข้อง') ?> <?= icon('external-link', 'icon-sm') ?></a></p>
  <?php endif; ?>

  <div class="alumni-actions">
    <div class="share-row">
      <?php $shareUrl = urlencode($shareLink); ?>
      <button type="button" class="btn btn-secondary btn-sm" data-print><?= icon('printer', 'icon-sm') ?> <?= $t('พิมพ์ / บันทึกเป็น PDF') ?></button>
      <a href="https://www.facebook.com/sharer/sharer.php?u=<?= $shareUrl ?>" target="_blank" rel="noopener" class="share-btn" data-share-facebook data-share-title="<?= e($name) ?>" data-share-url="<?= e($shareLink) ?>"><?= icon('facebook', 'icon-sm') ?> Facebook</a>
      <a href="https://line.me/R/msg/text/?<?= urlencode($name) . '%0A' . $shareUrl ?>" target="_blank" rel="noopener" class="share-btn"><?= icon('line', 'icon-sm') ?> Line</a>
      <button type="button" class="share-btn" data-copy-link="<?= e($shareLink) ?>" data-copied="<?= e($t('คัดลอกลิงก์แล้ว')) ?>"><?= icon('link', 'icon-sm') ?> <?= $t('คัดลอกลิงก์') ?></button>
    </div>
    <a href="<?= e($listUrl) ?>" class="btn btn-ghost btn-sm"><?= icon('chevron-left', 'icon-sm') ?> <?= $t('กลับไปทำเนียบ' . $kind['label']) ?></a>
  </div>
</div>

<?php include __DIR__ . '/layout/footer.php'; ?>
