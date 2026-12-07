<?php

declare(strict_types=1);

if (!defined('APP_VERSION')) {
    http_response_code(403);
    exit;
}

$zeroAction = (string)($GLOBALS['sblog_current_action'] ?? 'home');
$zeroIsHome = $zeroAction === 'home' && $status < 400;
$zeroHomeUrl = zero_url(url_for('home'));
$zeroLogoUrl = zero_safe_logo_url();
$zeroShowHeaderLogo = zero_option('show_header_logo', '1') === '1';
$zeroShowSiteTitle = zero_option('show_site_title', '0') === '1';
$zeroShowBackToTop = zero_option('show_back_to_top', '1') === '1';
$zeroEnableLightbox = zero_option('enable_lightbox', '1') === '1';
$zeroShowDarkToggle = zero_option('show_dark_toggle', '1') === '1';
$zeroFooterNote = trim(zero_option('footer_note'));
$zeroFooter = trim(setting('site_footer')) !== '' ? site_footer_text() : '© ' . date('Y') . ' ' . $siteName;
$zeroContent = zero_preview_links(zero_content($content, $zeroAction, $status));

$zeroNav = [
    ['label' => sblog_t('首页'), 'url' => $zeroHomeUrl, 'current' => $zeroIsHome],
    ['label' => sblog_t('归档'), 'url' => zero_url(url_for('archives')), 'current' => $active === 'archives'],
    ['label' => sblog_t('标签'), 'url' => zero_url(url_for('tags')), 'current' => $active === 'tags'],
    ['label' => sblog_t('友链'), 'url' => zero_url(url_for('links')), 'current' => $active === 'links'],
];
foreach ($navPages as $navPage) {
    $zeroNav[] = [
        'label' => $navPage['title'],
        'url' => zero_url(content_permalink($navPage)),
        'current' => $active === 'page:' . $navPage['slug'],
    ];
}
?>
<!doctype html>
<html lang="<?= h(sblog_i18n_locale()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="light dark">
  <meta name="theme-color" content="#f8fafc" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#0f1115" media="(prefers-color-scheme: dark)">
  <title><?= h($fullTitle) ?></title>
  <meta name="description" content="<?= h($description) ?>">
  <?php if ($keywords !== ''): ?><meta name="keywords" content="<?= h($keywords) ?>"><?php endif; ?>
  <meta property="og:title" content="<?= h($title) ?>">
  <meta property="og:description" content="<?= h($description) ?>">
  <meta property="og:site_name" content="<?= h($siteName) ?>">
  <meta property="og:type" content="<?= $zeroAction === 'post' && $status < 400 ? 'article' : 'website' ?>">
  <link rel="icon" href="<?= h(theme_favicon_url()) ?>">
  <link rel="alternate" type="application/rss+xml" href="<?= h(url_for('rss')) ?>" title="<?= h($siteName) ?>">
  <?= sblog_i18n_head() ?>
  <script>(function(){try{var t=localStorage.getItem('sblog-zero-theme');if(t==='dark'||t==='light'){document.documentElement.setAttribute('data-zero-theme',t);}}catch(e){}})();</script>
  <?php theme_action('head', $themeContext); ?>
  <?php if ($customHeadCode !== ''): ?><?= $customHeadCode . "\n" ?><?php endif; ?>
</head>
<body class="<?= h($bodyClass) ?> theme-zero<?= zero_show_excerpt() ? '' : ' zero-hide-excerpt' ?>" data-zero-lightbox="<?= $zeroEnableLightbox ? '1' : '0' ?>">
  <?php theme_action('body_open', $themeContext); ?>
  <a class="zero-skip-link" href="#main-content"><?= h(sblog_t('跳到正文')) ?></a>

  <div class="zero-sheet" id="top">
    <?php theme_action('header_before', $themeContext); ?>
    <?php if ($zeroShowHeaderLogo || $zeroShowSiteTitle): ?>
      <header class="zero-header">
        <?php if ($zeroShowHeaderLogo): ?>
          <a href="<?= h($zeroHomeUrl) ?>" rel="home" class="zero-logo-link" aria-label="<?= h($siteName) ?>">
            <?php if ($zeroLogoUrl !== ''): ?>
              <img src="<?= h($zeroLogoUrl) ?>" class="zero-logo-img" alt="<?= h($siteName) ?>">
            <?php else: ?>
              <svg class="zero-logo-svg" viewBox="0 0 180 112" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                <path d="M22 86 C34 94, 52 93, 60 83 C66 76, 62 67, 55 68 C48 69, 46 77, 53 82 C62 88, 76 81, 86 70" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" opacity="0.88"/>
                <path d="M74 34 L152 20 L118 82 L101 58 L74 34 Z" stroke="currentColor" stroke-width="2.1" stroke-linejoin="round"/>
                <path d="M152 20 L101 58 L104 78 L113 67" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            <?php endif; ?>
          </a>
        <?php endif; ?>
        <?php if ($zeroShowSiteTitle): ?>
          <?php if ($zeroIsHome): ?>
            <h1 class="zero-site-title"><a href="<?= h($zeroHomeUrl) ?>"><?= h($siteName) ?></a></h1>
          <?php else: ?>
            <div class="zero-site-title"><a href="<?= h($zeroHomeUrl) ?>"><?= h($siteName) ?></a></div>
          <?php endif; ?>
        <?php elseif ($zeroIsHome): ?>
          <h1 class="zero-sr-only"><?= h($siteName) ?></h1>
        <?php endif; ?>
        <hr class="zero-header-rule">
      </header>
    <?php elseif ($zeroIsHome): ?>
      <h1 class="zero-sr-only"><?= h($siteName) ?></h1>
    <?php endif; ?>
    <?php theme_action('header_after', $themeContext); ?>

    <main id="main-content" class="zero-main" tabindex="-1">
      <?php if ($flash): ?>
        <div class="zero-flash" role="status"><?= h($flash['message']) ?></div>
      <?php endif; ?>
      <?php theme_action('content_before', $themeContext); ?>
      <?= $zeroContent ?>
      <?php theme_action('content_after', $themeContext); ?>
    </main>

    <?php theme_action('footer_before', $themeContext); ?>
    <footer class="zero-footer">
      <hr class="zero-footer-rule">
      <nav id="nav-menu" class="zero-nav" role="navigation" aria-label="<?= h(sblog_t('主菜单')) ?>">
        <div class="zero-nav__links">
          <?php if (function_exists('sblog_menu_is_managed') && sblog_menu_is_managed()): ?>
            <?= sblog_menu_render($themeContext, ['item_tag' => 'span', 'item_class' => 'zero-nav-item', 'url' => static fn(string $url): string => zero_url($url)]) ?>
          <?php else: ?>
            <?php foreach ($zeroNav as $item): ?>
              <a href="<?= h($item['url']) ?>" class="zero-nav__link<?= $item['current'] ? ' current' : '' ?>"<?= $item['current'] ? ' aria-current="page"' : '' ?>><?= h($item['label']) ?></a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
        <?php if ($zeroShowDarkToggle): ?>
          <button type="button" class="zero-theme-toggle" data-zero-theme-toggle aria-label="<?= h(sblog_t('切换明暗模式')) ?>" title="<?= h(sblog_t('切换明暗模式')) ?>">
            <span class="zero-theme-toggle__icon" aria-hidden="true">◐</span>
            <span class="zero-theme-toggle__label" data-zero-theme-label>夜间</span>
          </button>
        <?php endif; ?>
      </nav>
    </footer>
    <?php theme_action('footer_after', $themeContext); ?>
  </div>

  <div class="zero-colophon">
    <span><?= h($zeroFooter) ?></span>
    <span class="zero-colophon__sep" aria-hidden="true">·</span>
    <a href="<?= h(url_for('rss')) ?>">RSS</a>
    <?php if ($zeroFooterNote !== ''): ?>
      <span class="zero-colophon__sep" aria-hidden="true">·</span>
      <span><?= h($zeroFooterNote) ?></span>
    <?php endif; ?>
    <?php if (trim(setting('footer_beian')) !== ''): ?>
      <span class="zero-colophon__sep" aria-hidden="true">·</span>
      <a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener noreferrer"><?= h(setting('footer_beian')) ?></a>
    <?php endif; ?>
  </div>

  <?php if ($zeroShowBackToTop): ?>
    <button type="button" id="back-to-top" class="zero-btt" aria-label="<?= h(sblog_t('返回顶部')) ?>" title="<?= h(sblog_t('返回顶部')) ?>" hidden></button>
  <?php endif; ?>

  <?php if ($zeroEnableLightbox): ?>
    <div class="zero-lightbox" id="zero-lightbox" hidden role="dialog" aria-modal="true" aria-label="<?= h(sblog_t('图片预览')) ?>">
      <button type="button" class="zero-lightbox__close" data-zero-lightbox-close aria-label="<?= h(sblog_t('关闭预览')) ?>">&times;</button>
      <img class="zero-lightbox__img" data-zero-lightbox-img alt="">
    </div>
  <?php endif; ?>

  <script src="<?= h(theme_asset_url('assets/theme.js')) ?>?v=<?= h((string)filemtime(__DIR__ . '/assets/theme.js')) ?>" defer></script>
  <script src="<?= h(asset_url('assets/index.js')) ?>?v=<?= h(APP_VERSION) ?>" defer></script>
  <?php theme_action('body_close', $themeContext); ?>
</body>
</html>
