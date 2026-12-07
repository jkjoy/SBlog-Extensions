<?php

declare(strict_types=1);

if (!defined('APP_VERSION')) {
    http_response_code(403);
    exit;
}

function zero_option(string $key, string $fallback = ''): string
{
    return theme_setting($key, $fallback, 'zero');
}

function zero_color_value(string $key, string $fallback): string
{
    $value = trim(zero_option($key, $fallback));
    return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtolower($value) : $fallback;
}

function zero_excerpt_limit(): int
{
    $raw = (int)zero_option('excerpt_length', '140');
    return in_array($raw, [90, 140, 200], true) ? $raw : 140;
}

function zero_show_excerpt(): bool
{
    return zero_option('show_excerpt', '1') === '1';
}

/** Carry theme preview parameter onto local public pages only. */
function zero_url(string $url): string
{
    if (($_GET['theme_preview'] ?? '') !== 'zero' || !is_admin() || $url === '' || $url[0] === '#') {
        return $url;
    }
    $parts = parse_url($url);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || str_starts_with($url, '//')) {
        return $url;
    }
    parse_str((string)($parts['query'] ?? ''), $query);
    $action = $query['a'] ?? '';
    $path = (string)($parts['path'] ?? '');
    if (
        isset($query['theme_preview'])
        || !is_string($action)
        || ($action !== '' && !in_array($action, ['home', 'post', 'page', 'archives', 'tags', 'tag', 'categories', 'category', 'links', 'search'], true))
        || preg_match('#/(?:admin|login|logout|forgot-password|reset-password|write|edit)(?:/|$)#', $path)
        || (preg_match('/\.[a-z0-9]+$/i', $path) && basename($path) !== 'index.php')
    ) {
        return $url;
    }
    $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
    if ($fragment !== '') {
        $url = substr($url, 0, -strlen($fragment));
    }
    return $url . (str_contains($url, '?') ? '&' : '?') . 'theme_preview=zero' . $fragment;
}

function zero_preview_links(string $html): string
{
    if (($_GET['theme_preview'] ?? '') !== 'zero' || !is_admin()) {
        return $html;
    }
    return preg_replace_callback('/\bhref="([^"]*)"/', static function (array $match): string {
        return 'href="' . h(zero_url(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))) . '"';
    }, $html) ?? $html;
}

function zero_safe_logo_url(): string
{
    $custom = trim(zero_option('logo_url'));
    if ($custom !== '') {
        $safe = safe_link_url($custom);
        if ($safe !== '#') {
            return $safe;
        }
    }
    if (function_exists('theme_logo_url')) {
        $siteLogo = trim((string)theme_logo_url());
        if ($siteLogo !== '' && !str_ends_with(strtolower($siteLogo), '/logo.png')) {
            return $siteLogo;
        }
    }
    return '';
}

function zero_excerpt(array $post, int $limit = 140): string
{
    $safe = public_content_context($post);
    $source = trim((string)($safe['excerpt'] ?? ''));
    if ($source === '') {
        $raw = (string)($safe['content'] ?? '');
        if ($raw !== '') {
            $html = markdown_to_html($raw);
            $source = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }
    $source = trim((string)preg_replace('/\s+/u', ' ', $source));
    if ($source === '') {
        return '';
    }
    if (mb_strlen($source, 'UTF-8') <= $limit) {
        return $source;
    }
    return rtrim(mb_substr($source, 0, $limit, 'UTF-8')) . '...';
}

function zero_render_post_list(array $posts, bool $showPinned = true): string
{
    if (!$posts) {
        return '<div class="zero-empty">' . h(sblog_t('暂无文章')) . '</div>';
    }
    $showExcerpt = zero_show_excerpt();
    $limit = zero_excerpt_limit();
    ob_start();
    ?>
    <div class="zero-post-list<?= $showExcerpt ? '' : ' zero-post-list--compact' ?>">
      <?php foreach ($posts as $post): ?>
        <?php $excerpt = $showExcerpt ? zero_excerpt($post, $limit) : ''; ?>
        <article class="zero-post-item">
          <h2 class="zero-post-title">
            <a class="zero-post-link" href="<?= h(zero_url(content_permalink($post))) ?>"><?= h($post['title']) ?></a>
            <?php if ($showPinned && !empty($post['is_pinned'])): ?>
              <span class="zero-pin-badge"><?= h(sblog_t('置顶')) ?></span>
            <?php endif; ?>
          </h2>
          <?php if ($showExcerpt && $excerpt !== ''): ?>
            <p class="zero-post-excerpt"><?= h($excerpt) ?></p>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
    <?php
    return (string)ob_get_clean();
}

function zero_render_pagination(int $page, int $totalPages): string
{
    if ($totalPages <= 1) {
        return '';
    }
    ob_start();
    ?>
    <nav class="zero-pagination page_next" aria-label="<?= h(sblog_t('文章分页')) ?>">
      <div class="zero-pagination__prev">
        <?php if ($page > 1): ?>
          <a rel="prev" href="<?= h(zero_url(home_page_url($page - 1))) ?>">&lt; Previous</a>
        <?php endif; ?>
      </div>
      <div class="zero-pagination__next">
        <?php if ($page < $totalPages): ?>
          <a rel="next" href="<?= h(zero_url(home_page_url($page + 1))) ?>">Next &gt;</a>
        <?php endif; ?>
      </div>
    </nav>
    <?php
    return (string)ob_get_clean();
}

function zero_render_home(): string
{
    $page = max(1, (int)($_GET['p'] ?? 1));
    $perPage = max(1, (int)setting('posts_per_page', '10'));
    $totalPosts = count_published_posts();
    $totalPages = max(1, (int)ceil($totalPosts / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $posts = fetch_published_posts($perPage, ($page - 1) * $perPage);

    return '<section class="zero-feed" aria-label="' . h(sblog_t('文章列表')) . '">'
        . zero_render_post_list($posts, true)
        . '</section>'
        . zero_render_pagination($page, $totalPages);
}

function zero_render_archives(): string
{
    $posts = fetch_archive_posts();
    if (!$posts) {
        return '<section class="zero-archives"><h1 class="zero-section-title">' . h(sblog_t('归档')) . '</h1><div class="zero-empty">' . h(sblog_t('归档还是空的。')) . '</div></section>';
    }
    $groups = [];
    foreach ($posts as $post) {
        $year = date('Y', (int)$post['published_at']);
        $groups[$year][] = $post;
    }
    ob_start();
    ?>
    <section class="zero-archives">
      <h1 class="zero-section-title"><?= h(sblog_t('归档')) ?></h1>
      <?php foreach ($groups as $year => $yearPosts): ?>
        <div class="zero-archive-year">
          <h2 class="zero-archive-year__heading"><?= h($year) ?></h2>
          <ul class="zero-archive-list">
            <?php foreach ($yearPosts as $post): $ts = (int)$post['published_at']; ?>
              <li class="zero-archive-item">
                <time class="zero-archive-date" datetime="<?= h(date('Y-m-d', $ts)) ?>"><?= h(date('m-d', $ts)) ?></time>
                <a class="zero-archive-link" href="<?= h(zero_url(content_permalink($post))) ?>"><?= h($post['title']) ?></a>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endforeach; ?>
    </section>
    <?php
    return (string)ob_get_clean();
}

/** Preserve core gated detail views, forms, and plugin comment identity hooks. */
function zero_content(string $content, string $action, int $status): string
{
    if ($status >= 400) {
        return $content;
    }
    if ($action === 'home') {
        return zero_render_home();
    }
    if ($action === 'archives') {
        return zero_render_archives();
    }
    return $content;
}

add_theme_action('head', static function (array $context): string {
    $accent = zero_color_value('accent_color', '#991b1b');
    $btt = zero_color_value('back_to_top_color', '#f96e57');
    return '<style>:root{--zero-accent:' . h($accent) . ';--zero-btt:' . h($btt) . ';}</style>' . "\n";
}, 20);
