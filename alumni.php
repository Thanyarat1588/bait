<?php
/**
 * BAIT - ศิษย์เก่า: ศิษย์เก่าดีเด่น (?type=outstanding) or บัณฑิตกิตติมศักดิ์ (?type=honorary), each its own page
 * (reached from the ศิษย์เก่า dropdown in the menu). The newest year is shown as large photo cards; earlier years
 * follow as a smaller gallery, one block per year; the year buttons show one year at a time (main.js; without JS every year shows). A card opens alumni-detail.php. Data: admin › ศิษย์เก่า.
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

$kinds = alumniKinds();
$type  = $_GET['type'] ?? 'outstanding';
if (!isset($kinds[$type])) $type = 'outstanding';
$kindLabel = $kinds[$type]['label'];

$people = alumniList($type);
$byYear = [];
foreach ($people as $p) $byYear[(int)$p['award_year']][] = $p;
krsort($byYear);
$latestYear = $byYear ? array_key_first($byYear) : null;
$latest     = $latestYear !== null ? $byYear[$latestYear] : [];
$olderYears = array_slice($byYear, 1, null, true);

trackPageView($_SERVER['REQUEST_URI'], $kindLabel);
$pageTitle = $t('ทำเนียบ' . $kindLabel);
$metaDesc  = $type === 'honorary'
    ? $t('ทำเนียบบัณฑิตกิตติมศักดิ์ของคณะบริหารธุรกิจและเทคโนโลยีสารสนเทศ มหาวิทยาลัยเทคโนโลยีราชมงคลสุวรรณภูมิ แยกตามปีการศึกษา')
    : $t('ทำเนียบศิษย์เก่าดีเด่นของคณะบริหารธุรกิจและเทคโนโลยีสารสนเทศ มหาวิทยาลัยเทคโนโลยีราชมงคลสุวรรณภูมิ แยกตามปีการศึกษา');
if ($latest && !empty($latest[0]['image'])) $ogImage = $latest[0]['image'];
$canonicalUrl = BASE_URL_ABSOLUTE . '/alumni.php?type=' . $type . '&lang=' . $lang;
$activePage    = 'alumni';
$activeSubPage = 'alumni-' . $type;
include __DIR__ . '/layout/header.php';

$breadcrumbItems = [
    ['label' => $t('หน้าหลัก'), 'url' => BASE_URL . '/'],
    ['label' => $t($kindLabel)],
];
$fullName = fn(array $p) => trim($p['prefix'] . $p['full_name']);
$detailUrl = fn(array $p) => BASE_URL . '/alumni-detail.php?id=' . (int)$p['alumni_id'] . '&lang=' . $lang;
// first letter of the name for a person with no photo yet (skips a Thai title such as นาย / ดร.)
$initial = fn(array $p) => mb_substr(preg_replace('/^(นาย|นางสาว|นาง|ดร\.|ผศ\.|รศ\.|ศ\.)+/u', '', $p['full_name']), 0, 1, 'UTF-8');
?>

<section class="page-hero">
  <div class="container">
    <h1><?= $t('ทำเนียบ' . $kindLabel) ?></h1>
    <?= breadcrumb($breadcrumbItems) ?>
  </div>
</section>

<div class="container section">

  <?php if (!$people): ?>
  <div class="empty-state">
    <?= icon('award') ?>
    <div><?= $t('ยังไม่มีข้อมูล' . $kindLabel) ?></div>
  </div>
  <?php else: ?>

  <div class="alumni-year-head">
    <h2><?= $t($kindLabel) ?> <?= $t('ประจำปีการศึกษา') ?> <?= (int)$latestYear ?></h2>
    <span class="text-muted"><?= count($latest) ?> <?= $t('ท่าน') ?></span>
  </div>
  <div class="alumni-grid">
    <?php foreach ($latest as $p): ?>
    <a class="alumni-card reveal" href="<?= e($detailUrl($p)) ?>">
      <span class="alumni-card__pic">
        <?php if ($p['image']): ?>
        <img src="<?= UPLOAD_URL . '/' . e($p['image']) ?>" alt="<?= e($fullName($p)) ?>" loading="lazy"<?= imgSizeAttrs($p['image']) ?>>
        <?php else: ?>
        <span class="alumni-noimg" aria-hidden="true"><?= e($initial($p)) ?></span>
        <?php endif; ?>
        <span class="alumni-badge"><?= icon('star', 'icon-sm') ?> <?= (int)$p['award_year'] ?></span>
      </span>
      <span class="alumni-card__body">
        <span class="alumni-card__name"><?= e($fullName($p)) ?></span>
        <?php if ($p['degree'] !== ''): ?><span class="alumni-card__degree"><?= e($t($p['degree'])) ?></span><?php endif; ?>
        <?php if ($type === 'outstanding' && $p['award_title'] !== ''): ?><span class="alumni-card__award"><?= e($t($p['award_title'])) ?></span><?php endif; ?>
        <?php if ($type === 'honorary' && $p['positions']): $pos = $p['positions'][0]; // card: บัณฑิตกิตติมศักดิ์ shows only the first position, ศิษย์เก่าดีเด่น none (all of them are on the detail page) ?>
        <span class="alumni-card__pos"><?= e($t($pos['position'])) ?><?= $pos['organization'] !== '' ? ' · ' . e($t($pos['organization'])) : '' ?></span>
        <?php endif; ?>
        <span class="alumni-card__more"><?= $t('ดูประวัติ') ?> <?= icon('arrow-right', 'icon-sm') ?></span>
      </span>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if ($olderYears): ?>
  <section class="alumni-gallery" aria-labelledby="alumniGalleryHead" data-year-switch>
    <h2 id="alumniGalleryHead"><?= $t('ทำเนียบปีที่ผ่านมา') ?></h2>
    <nav class="alumni-years" aria-label="<?= $t('เลือกปีการศึกษา') ?>">
      <?php foreach (array_keys($olderYears) as $y): ?><a href="#y<?= (int)$y ?>"><?= (int)$y ?></a><?php endforeach; ?>
    </nav>
    <?php foreach ($olderYears as $y => $list): ?>
    <div class="alumni-gyear" id="y<?= (int)$y ?>">
      <h3><?= $t('ปีการศึกษา') ?> <?= (int)$y ?> <small class="text-muted">(<?= count($list) ?> <?= $t('ท่าน') ?>)</small></h3>
      <div class="alumni-thumbs">
        <?php foreach ($list as $p): ?>
        <a class="alumni-thumb" href="<?= e($detailUrl($p)) ?>">
          <?php if ($p['image']): ?>
          <img src="<?= UPLOAD_URL . '/' . e($p['image']) ?>" alt="" loading="lazy"<?= imgSizeAttrs($p['image']) ?>>
          <?php else: ?>
          <span class="alumni-noimg" aria-hidden="true"><?= e($initial($p)) ?></span>
          <?php endif; ?>
          <span class="alumni-thumb__name"><?= e($fullName($p)) ?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <?php endif; ?>
</div>

<?php include __DIR__ . '/layout/footer.php'; ?>
