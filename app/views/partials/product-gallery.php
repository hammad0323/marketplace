<?php
/** @var array $images @var array $p @var array $videos (optional) */
$videos = $videos ?? [];
if (!$images) {
    $images = [['file_path' => null, 'alt_text' => $p['name'], 'caption' => null, 'id' => 0]];
}
// Slides: all images first (variant photos keep their positions), then videos.
$slides = [];
foreach ($images as $img) {
    $slides[] = ['type' => 'image'] + $img;
}
$fallbackPoster = $images[0]['file_path'] ?? null;
foreach ($videos as $v) {
    $slides[] = ['type' => 'video', 'poster' => $v['poster_path'] ?: $fallbackPoster] + $v;
}
?>
<div class="gallery" data-gallery>
  <div class="gallery__main">
    <?php foreach ($slides as $i => $s): ?>
      <figure class="gallery__slide<?= $i === 0 ? ' is-active' : '' ?><?= $s['type'] === 'video' ? ' gallery__slide--video' : '' ?>" data-gallery-slide="<?= $i ?>">
        <?php if ($s['type'] === 'video'): ?>
          <video class="gallery__video" controls playsinline preload="none" poster="<?= e(media_url($s['poster'])) ?>" aria-label="<?= e($s['title'] ?: $p['name'] . ' video') ?>">
            <source src="<?= e(media_url($s['file_path'])) ?>" type="<?= e($s['mime_type'] === 'video/quicktime' ? 'video/mp4' : $s['mime_type']) ?>">
          </video>
          <?php if (!empty($s['title'])): ?><figcaption><?= e($s['title']) ?></figcaption><?php endif; ?>
        <?php else: ?>
          <div class="gallery__zoom" data-zoom="<?= e(media_url($s['file_path'])) ?>">
            <img src="<?= e(media_url($s['file_path'])) ?>" alt="<?= e($s['alt_text'] ?: $p['name']) ?>" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> width="1200" height="1500">
          </div>
          <?php if (!empty($s['caption'])): ?><figcaption><?= e($s['caption']) ?></figcaption><?php endif; ?>
        <?php endif; ?>
      </figure>
    <?php endforeach; ?>
    <?php if (count($slides) > 1): ?>
      <button type="button" class="gallery__arrow gallery__arrow--prev" data-gallery-prev aria-label="Previous"><i class="bi bi-chevron-left"></i></button>
      <button type="button" class="gallery__arrow gallery__arrow--next" data-gallery-next aria-label="Next"><i class="bi bi-chevron-right"></i></button>
    <?php endif; ?>
    <button type="button" class="gallery__expand" data-lightbox-open aria-label="Open full-screen gallery"><i class="bi bi-arrows-fullscreen"></i></button>
    <?php if ($videos): ?>
      <button type="button" class="gallery__watch" data-gallery-thumb="<?= count($images) ?>"><i class="bi bi-play-fill"></i> Watch video</button>
    <?php endif; ?>
  </div>
  <?php if (count($slides) > 1): ?>
    <div class="gallery__thumbs" role="tablist" aria-label="Product images and videos">
      <?php foreach ($slides as $i => $s): ?>
        <button type="button" class="gallery__thumb<?= $i === 0 ? ' is-active' : '' ?><?= $s['type'] === 'video' ? ' gallery__thumb--video' : '' ?>" data-gallery-thumb="<?= $i ?>" aria-label="<?= $s['type'] === 'video' ? 'Play video' : 'Show image ' . ($i + 1) ?>">
          <img src="<?= e(media_url($s['type'] === 'video' ? $s['poster'] : $s['file_path'])) ?>" alt="" loading="lazy" width="160" height="200">
          <?php if ($s['type'] === 'video'): ?><span class="gallery__play" aria-hidden="true"><i class="bi bi-play-fill"></i></span><?php endif; ?>
        </button>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
