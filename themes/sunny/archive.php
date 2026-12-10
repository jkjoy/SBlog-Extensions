<?php
declare(strict_types=1);

/** Public statistics share the same publication boundary as the archive itself. */
function sunny_archive_data(): array
{
    $now = time();
    $posts = all_rows(
        'SELECT id, slug, title, kind, published_at, views, category_id, author_id, tags
         FROM posts WHERE kind = ? AND status = ? AND published_at > 0 AND published_at <= ?
         ORDER BY published_at DESC, id DESC',
        ['post', 'published', $now]
    );
    $comments = [];
    foreach (all_rows(
        "SELECT c.post_id, COUNT(*) AS total FROM comments c JOIN posts p ON p.id = c.post_id
         WHERE c.status = ? AND p.status = ? AND p.published_at > 0 AND p.published_at <= ?
           AND ((p.kind = ? AND COALESCE(p.content_password_hash, '') = '')
             OR (p.kind = ? AND p.allow_comments = 1)) GROUP BY c.post_id",
        ['approved', 'published', $now, 'post', 'page']
    ) as $row) {
        $comments[(int)$row['post_id']] = max(0, (int)$row['total']);
    }
    $categories = [];
    foreach (all_rows('SELECT id, name, slug FROM categories ORDER BY sort_order ASC, id DESC') as $category) {
        $categories[(int)$category['id']] = $category;
    }
    $pages = all_rows(
        'SELECT author_id FROM posts WHERE kind = ? AND status = ? AND published_at > 0 AND published_at <= ?',
        ['page', 'published', $now]
    );
    $groups = $days = $months = $tags = $authors = $usedCategories = [];
    $views = 0;
    foreach ($posts as $post) {
        $timestamp = (int)$post['published_at'];
        $groups[(int)date('Y', $timestamp)][] = $post;
        $day = date('Y-m-d', $timestamp);
        $month = date('Y-m', $timestamp);
        $days[$day] = ($days[$day] ?? 0) + 1;
        $months[$month] = ($months[$month] ?? 0) + 1;
        $views += max(0, (int)($post['views'] ?? 0));
        $author = (int)($post['author_id'] ?? 0);
        if ($author > 0) $authors[$author] = true;
        $category = (int)($post['category_id'] ?? 0);
        if (isset($categories[$category])) $usedCategories[$category] = true;
        foreach (post_tags($post) as $label) $tags[$label] = true;
    }
    foreach ($pages as $page) {
        $author = (int)($page['author_id'] ?? 0);
        if ($author > 0) $authors[$author] = true;
    }
    return compact('posts', 'comments', 'categories', 'pages', 'groups', 'days', 'months', 'tags', 'authors', 'usedCategories', 'views');
}

/** A server-rendered chart remains available without another script or CDN. */
function sunny_archive_trend(array $months): string
{
    $first = new DateTimeImmutable('first day of this month 00:00:00');
    $first = $first->modify('-11 months');
    $series = [];
    for ($index = 0; $index < 12; $index++) {
        $month = $first->modify('+' . $index . ' months');
        $series[] = ['date' => $month, 'count' => (int)($months[$month->format('Y-m')] ?? 0)];
    }
    $maximum = max(4, (int)(ceil(max(array_column($series, 'count')) / 4) * 4));
    $points = [];
    foreach ($series as $index => $item) {
        $points[] = [round(32 + $index * 46.5, 2), round(142 - $item['count'] / $maximum * 116, 2)];
    }
    $line = implode(' ', array_map(static fn(array $point): string => $point[0] . ',' . $point[1], $points));
    $description = implode('；', array_map(static fn(array $item): string => $item['date']->format('Y年n月') . ' ' . $item['count'] . ' 篇', $series));
    ob_start();
    ?>
    <section class="sunny-archive-trend" aria-labelledby="sunny-archive-trend-title">
      <header class="sunny-archive-card-heading"><div><h2 id="sunny-archive-trend-title">发布趋势</h2><p>最近 12 个月的文章发布情况</p></div><span class="sunny-archive-total"><strong><?= number_format(array_sum(array_column($series, 'count'))) ?></strong> 篇</span></header>
      <svg class="sunny-archive-chart" viewBox="0 0 560 176" role="img" aria-labelledby="sunny-archive-chart-title sunny-archive-chart-description">
        <title id="sunny-archive-chart-title">最近十二个月发布趋势</title><desc id="sunny-archive-chart-description"><?= h($description) ?></desc>
        <?php for ($step = 0; $step <= 4; $step++): $y = 142 - $step * 29; ?>
          <line class="sunny-archive-chart-grid" x1="32" x2="544" y1="<?= $y ?>" y2="<?= $y ?>"/><text class="sunny-archive-chart-tick" x="24" y="<?= $y + 4 ?>" text-anchor="end"><?= h((string)($maximum / 4 * $step)) ?></text>
        <?php endfor; ?>
        <polygon class="sunny-archive-chart-area" points="32,142 <?= h($line) ?> 543.5,142"/>
        <polyline class="sunny-archive-chart-line" points="<?= h($line) ?>"/>
        <?php foreach ($series as $index => $item): ?>
          <circle class="sunny-archive-chart-point" cx="<?= $points[$index][0] ?>" cy="<?= $points[$index][1] ?>" r="3"><title><?= h($item['date']->format('Y年n月') . ' · ' . $item['count'] . ' 篇文章') ?></title></circle>
          <text class="sunny-archive-chart-label" x="<?= $points[$index][0] ?>" y="164" text-anchor="middle"><?= h($item['date']->format('n月')) ?></text>
        <?php endforeach; ?>
      </svg>
    </section>
    <?php
    return (string)ob_get_clean();
}

function sunny_archive_heatmap(int $year, array $days, int $total): string
{
    $first = new DateTimeImmutable($year . '-01-01');
    $length = (int)$first->format('L') + 365;
    $offset = (int)$first->format('w');
    $weeks = (int)ceil(($length + $offset) / 7);
    ob_start();
    ?>
    <div class="sunny-archive-heatmap" aria-label="<?= h($year . ' 年发文记录') ?>">
      <div class="sunny-archive-heatmap-heading"><h2 id="sunny-archive-selected-year"><?= $year ?> 年 · 发文记录</h2><span><?= $total ?> 篇文章</span></div>
      <div class="sunny-archive-heatmap-scroll" tabindex="0" role="group" aria-label="全年发文热力图，可横向滚动">
        <div class="sunny-archive-heatmap-months" style="--sunny-archive-weeks:<?= $weeks ?>">
          <?php for ($month = 1; $month <= 12; $month++): $date = $first->setDate($year, $month, 1); $column = (int)floor(((int)$first->diff($date)->days + $offset) / 7) + 1; ?>
            <span style="grid-column:<?= $column ?>"><?= $month ?>月</span>
          <?php endfor; ?>
        </div>
        <div class="sunny-archive-heatmap-grid" style="--sunny-archive-weeks:<?= $weeks ?>">
          <?php for ($index = 0; $index < $weeks * 7; $index++): $day = $index - $offset; ?>
            <?php if ($day < 0 || $day >= $length): ?><span class="sunny-archive-heatmap-day is-empty" aria-hidden="true"></span>
            <?php else: $date = $first->modify('+' . $day . ' days'); $key = $date->format('Y-m-d'); $count = (int)($days[$key] ?? 0); $level = min(4, $count); $label = $date->format('Y年n月j日') . ' · ' . $count . ' 篇文章'; ?>
              <?php if ($count > 0): ?><a class="sunny-archive-heatmap-day level-<?= $level ?>" href="#sunny-archive-date-<?= h($key) ?>" title="<?= h($label) ?>" aria-label="<?= h($label) ?>"></a>
              <?php else: ?><span class="sunny-archive-heatmap-day level-0" title="<?= h($label) ?>" aria-hidden="true"></span><?php endif; ?>
            <?php endif; ?>
          <?php endfor; ?>
        </div>
      </div>
      <div class="sunny-archive-heatmap-legend" aria-hidden="true"><span>少</span><?php for ($level = 0; $level <= 4; $level++): ?><i class="level-<?= $level ?>"></i><?php endfor; ?><span>多</span></div>
    </div>
    <?php
    return (string)ob_get_clean();
}

function sunny_archive_render(): string
{
    $data = sunny_archive_data();
    extract($data, EXTR_SKIP);
    $firstTimestamp = $posts === [] ? null : (int)$posts[array_key_last($posts)]['published_at'];
    $firstDate = $firstTimestamp !== null ? new DateTimeImmutable(date('Y-m-d', $firstTimestamp)) : null;
    $elapsed = $firstDate !== null ? (int)$firstDate->diff(new DateTimeImmutable('today'))->days + 1 : 0;
    $years = array_keys($groups);
    $requested = $_GET['archive_year'] ?? '';
    $selected = is_scalar($requested) && preg_match('/^[1-9]\d{3}$/D', (string)$requested) && isset($groups[(int)$requested]) ? (int)$requested : ($years[0] ?? null);
    $overview = [
        ['内容', count($posts) + count($pages)], ['公开评论', array_sum($comments)], ['分类', count($usedCategories)],
        ['标签', count($tags)], ['页面', count($pages)], ['作者', count($authors)],
    ];
    ob_start();
    ?>
    <section class="sunny-archive sunny-archive-dashboard" aria-label="文章归档与统计">
      <h1 class="sunny-sr-only">文章归档与统计</h1>
      <section class="sunny-archive-hero sunny-archive-card" aria-label="创作记录">
        <div class="sunny-archive-hero-intro"><p class="sunny-archive-eyebrow">一篇一篇，记录走过的时光</p><div class="sunny-archive-days"><?= number_format($elapsed) ?><small>个日夜</small></div><p class="sunny-archive-start"><?= $firstTimestamp !== null ? '首篇发布于 ' . h(date('Y年n月j日', $firstTimestamp)) : '等待第一篇文章，开启新的故事' ?></p></div>
        <dl class="sunny-archive-hero-stats"><div><dt>文章</dt><dd><?= number_format(count($posts)) ?></dd></div><div><dt>公开评论</dt><dd><?= number_format(array_sum($comments)) ?></dd></div><div><dt>累计阅读</dt><dd><?= number_format($views) ?></dd></div><div><dt>标签</dt><dd><?= number_format(count($tags)) ?></dd></div></dl>
      </section>
      <section class="sunny-archive-activity sunny-archive-card" aria-label="发布趋势与内容概览">
        <?= sunny_archive_trend($months) ?>
        <section class="sunny-archive-overview" aria-labelledby="sunny-archive-overview-title"><header class="sunny-archive-card-heading"><div><h2 id="sunny-archive-overview-title">内容概览</h2><p>已公开的网站内容</p></div></header><dl class="sunny-archive-overview-stats"><?php foreach ($overview as [$label, $count]): ?><div><dd><?= number_format($count) ?></dd><dt><?= h($label) ?></dt></div><?php endforeach; ?></dl></section>
      </section>
      <?php if ($selected !== null): ?>
        <div class="sunny-archive-records" id="sunny-archive-records">
          <nav class="sunny-archive-years" aria-label="按年份查看文章"><?php foreach ($years as $year): ?><a href="<?= h(url_with_query(sunny_url('archives'), ['archive_year' => $year]) . '#sunny-archive-records') ?>"<?= $selected === $year ? ' aria-current="page"' : '' ?>><?= $year ?></a><?php endforeach; ?></nav>
          <section class="sunny-archive-timeline sunny-archive-card" aria-labelledby="sunny-archive-selected-year">
            <?= sunny_archive_heatmap($selected, $days, count($groups[$selected])) ?>
            <?php $currentMonth = null; $renderedDates = []; foreach ($groups[$selected] as $post): $timestamp = (int)$post['published_at']; $month = date('n', $timestamp); $date = date('Y-m-d', $timestamp); $category = $categories[(int)($post['category_id'] ?? 0)] ?? null; $count = $comments[(int)$post['id']] ?? 0; ?>
              <?php if ($currentMonth !== $month): ?><?php if ($currentMonth !== null): ?></ol><?php endif; ?><?php $currentMonth = $month; ?><h3 class="sunny-archive-month"><?= h($month) ?>月</h3><ol class="sunny-archive-entries"><?php endif; ?>
              <li class="sunny-archive-entry"<?= !isset($renderedDates[$date]) ? ' id="sunny-archive-date-' . h($date) . '"' : '' ?>>
                <div class="sunny-archive-entry-main"><time class="sunny-archive-day" datetime="<?= h($date) ?>"><?= h(date('j', $timestamp)) ?>日</time><a class="sunny-archive-entry-title" href="<?= h(sunny_preview_url(content_permalink($post))) ?>"><?= h((string)$post['title']) ?></a><span class="sunny-archive-comment-count" aria-label="<?= $count ?> 条公开评论"><?= sunny_icon('comment-square', 13) ?><?= $count ?></span></div>
                <div class="sunny-archive-entry-meta"><?= h(date('Y.m.d', $timestamp)) ?><?php if ($category): ?><span aria-hidden="true"> · </span><a href="<?= h(sunny_url('category', ['slug' => (string)$category['slug']])) ?>"><?= h((string)$category['name']) ?></a><?php endif; ?></div>
              </li>
            <?php $renderedDates[$date] = true; endforeach; ?><?php if ($currentMonth !== null): ?></ol><?php endif; ?>
          </section>
        </div>
      <?php else: ?><div class="sunny-empty"><p>归档还是空的，第一篇故事正等着开始。</p></div><?php endif; ?>
    </section>
    <?php
    return (string)ob_get_clean();
}
