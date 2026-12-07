<?php

declare(strict_types=1);

// SBLOG_CORE_ROOT=/path/to/Simple-PHP-Blog php scripts/test-zero.php [--keep]
// SBLOG_CORE_ROOT=/path/to/Simple-PHP-Blog php scripts/test-zero.php --prepare /tmp/sblog-zero-preview
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

function zero_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function zero_test_copy(string $source, string $destination): void
{
    zero_test_assert(!is_link($source), 'Fixture sources cannot be symlinks.');
    if (is_dir($source)) {
        if (!is_dir($destination)) {
            mkdir($destination, 0700, true);
        }
        foreach (new FilesystemIterator($source, FilesystemIterator::SKIP_DOTS) as $entry) {
            zero_test_copy($entry->getPathname(), $destination . '/' . $entry->getFilename());
        }
    } else {
        zero_test_assert(is_file($source), 'Missing fixture source: ' . $source);
        zero_test_assert(copy($source, $destination), 'Could not copy fixture source: ' . $source);
    }
}

function zero_test_remove_dir(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }
    foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            zero_test_remove_dir($entry->getPathname());
        } else {
            @unlink($entry->getPathname());
        }
    }
    @rmdir($directory);
}

function zero_test_core_root(): string
{
    static $root;
    if (is_string($root)) {
        return $root;
    }
    $configured = getenv('SBLOG_CORE_ROOT');
    zero_test_assert(is_string($configured) && trim($configured) !== '', 'Set SBLOG_CORE_ROOT to a readable Simple PHP Blog source directory.');
    $resolved = realpath($configured);
    zero_test_assert(is_string($resolved) && is_dir($resolved), 'SBLOG_CORE_ROOT is not a source directory.');
    foreach (['index.php', 'router.php', 'favicon.png', 'logo.png', 'assets'] as $source) {
        zero_test_assert(is_readable($resolved . '/' . $source), 'Missing or unreadable core source: ' . $source);
    }
    return $root = $resolved;
}

function zero_test_load_schema(): void
{
    $needed = array_fill_keys([
        'table_columns',
        'content_contains_image',
        'import_legacy_local_media',
        'ensure_comment_columns',
        'ensure_schema',
        'migrate_legacy_schema',
        'default_settings',
    ], true);
    $tokens = token_get_all((string)file_get_contents(zero_test_core_root() . '/index.php'));
    for ($i = 0, $count = count($tokens); $i < $count; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
            continue;
        }
        $j = $i + 1;
        while (isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
            $j++;
        }
        $name = is_array($tokens[$j] ?? null) ? $tokens[$j][1] : '';
        if (!isset($needed[$name])) {
            continue;
        }
        $code = '';
        $depth = 0;
        for (; $i < $count; $i++) {
            $token = $tokens[$i];
            $code .= is_array($token) ? $token[1] : $token;
            if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($token === '}' && --$depth === 0) {
                break;
            }
        }
        eval($code);
        unset($needed[$name]);
    }
    zero_test_assert($needed === [], 'Missing core schema helpers.');
}

function zero_test_prepare(string $directory): PDO
{
    zero_test_assert($directory !== '' && !file_exists($directory), 'Provide a new temporary fixture directory.');
    mkdir($directory, 0700, true);
    file_put_contents($directory . '/.zero-test-fixture', 'Isolated Zero HTTP fixture.');
    foreach (['data', 'cache', 'uploads', 'themes', 'plugins', 'sessions'] as $child) {
        mkdir($directory . '/' . $child, 0700);
    }
    foreach (['index.php', 'router.php', 'favicon.png', 'logo.png', 'assets'] as $source) {
        zero_test_copy(zero_test_core_root() . '/' . $source, $directory . '/' . $source);
    }
    zero_test_copy(dirname(__DIR__) . '/themes/zero', $directory . '/themes/zero');

    if (!defined('DATABASE_MAINTENANCE_VERSION')) {
        define('DATABASE_MAINTENANCE_VERSION', 2);
    }
    if (!defined('UPLOAD_DIR')) {
        define('UPLOAD_DIR', $directory . '/uploads');
    }
    zero_test_load_schema();

    $database = 'blog-' . bin2hex(random_bytes(8)) . '.sqlite';
    file_put_contents($directory . '/data/config.php', '<?php return ' . var_export(['db_file' => $database], true) . ';');
    file_put_contents($directory . '/data/install.lock', 'fixture');

    $pdo = new PDO('sqlite:' . $directory . '/data/' . $database, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    ensure_schema($pdo);

    $now = time();
    $settings = array_replace(default_settings(), [
        'site_name' => '零度笔记',
        'site_tagline' => '极简单栏写作空间',
        'site_footer' => '© 2026 零度笔记',
        'active_theme' => 'zero',
        'posts_per_page' => '3',
        'comments_enabled' => '1',
    ]);
    $stmt = $pdo->prepare('INSERT OR REPLACE INTO settings(name,value) VALUES(?,?)');
    foreach ($settings as $k => $v) {
        $stmt->execute([$k, (string)$v]);
    }

    $pdo->prepare('INSERT INTO users(username, password_hash, nickname, email, created_at) VALUES(?,?,?,?,?)')
        ->execute(['admin', password_hash('TestPass123!', PASSWORD_DEFAULT), '林孽', 'admin@example.test', $now]);
    $authorId = (int)$pdo->lastInsertId();

    $pdo->prepare('INSERT INTO categories(name, slug, description, created_at, updated_at) VALUES(?,?,?,?,?)')
        ->execute(['随笔', 'essays', '日常随笔', $now, $now]);
    $catId = (int)$pdo->lastInsertId();

    $posts = [
        [
            'title' => '完善 Zero 极简主题',
            'slug' => 'zero-minimal-theme',
            'excerpt' => '移植自零度 Zero 的单栏简约风格：居中白纸容器、手绘纸飞机、波浪标题下划线与克制的留白排版。',
            'content' => "移植自零度 Zero 的单栏简约风格，主打安静纯粹的阅读体验。\n\n> 好的排版应当像白纸一样退居文字之后。\n\n支持行内代码 `theme_setting('accent_color')` 与清晰的代码块：\n\n```php\necho 'Hello Zero';\n```\n\n也支持列表与长链接 https://github.com/jkjoy/SBlog-Extensions 。",
            'tags' => '["设计","主题"]',
            'is_pinned' => 1,
            'password' => '',
            'published_at' => $now - 3600,
        ],
        [
            'title' => '在慢节奏里写长信',
            'slug' => 'slow-letters',
            'excerpt' => '没有弹窗与花哨装饰，只留下一张居中的白纸、几行舒朗的文字和一架轻轻起飞的纸飞机。',
            'content' => "没有弹窗与花哨装饰，只留下一张居中的白纸、几行舒朗的文字和一架轻轻起飞的纸飞机。\n\n1. 保持单栏聚焦\n2. 保留恰到好处的字距\n3. 让夜间阅读同样柔和",
            'tags' => '["随笔"]',
            'is_pinned' => 0,
            'password' => '',
            'published_at' => $now - 86400 * 2,
        ],
        [
            'title' => '上锁的私人手记',
            'slug' => 'locked-note',
            'excerpt' => 'PASSWORD_EXCERPT_LEAK',
            'content' => 'PASSWORD_BODY_LEAK',
            'tags' => '["随笔"]',
            'is_pinned' => 0,
            'password' => password_hash('zero-secret', PASSWORD_DEFAULT),
            'published_at' => $now - 86400 * 5,
        ],
        [
            'title' => '第二页的旧日归档文章',
            'slug' => 'second-page-post',
            'excerpt' => '用于验证 < Previous 与 Next > 分页导航是否正常展示并跳转。',
            'content' => '用于验证分页导航是否正常展示并跳转。',
            'tags' => '["归档"]',
            'is_pinned' => 0,
            'password' => '',
            'published_at' => $now - 86400 * 10,
        ],
    ];

    $postStmt = $pdo->prepare('INSERT INTO posts(author_id, category_id, slug, title, content, excerpt, content_password_hash, kind, tags, views, is_pinned, allow_comments, status, published_at, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $firstPostId = 0;
    foreach ($posts as $idx => $p) {
        $postStmt->execute([
            $authorId, $catId, $p['slug'], $p['title'], $p['content'], $p['excerpt'], $p['password'],
            'post', $p['tags'], 42 - $idx * 5, $p['is_pinned'], 1, 'published',
            $p['published_at'], $p['published_at'], $p['published_at'],
        ]);
        if ($idx === 0) {
            $firstPostId = (int)$pdo->lastInsertId();
        }
    }

    // Independent page
    $postStmt->execute([
        $authorId, null, 'about', '关于', '这是一个使用 Zero 主题搭建的极简独立博客。', '关于零度笔记', '',
        'page', '[]', 12, 0, 1, 'published', $now - 86400, $now - 86400, $now - 86400,
    ]);

    $pdo->prepare('INSERT INTO tag_meta(label, slug, updated_at) VALUES(?,?,?)')->execute(['随笔', 'notes', $now]);

    // Sample comment + reply
    $cStmt = $pdo->prepare('INSERT INTO comments(post_id, parent_id, author_name, author_email, author_url, content, status, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?,?)');
    $cStmt->execute([$firstPostId, 0, '访客阿澈', 'ache@example.test', 'https://example.test', '很喜欢这种干净克制的单栏纸面风格，波浪下划线很有辨识度！', 'approved', $now - 1800, $now - 1800]);
    $parentCommentId = (int)$pdo->lastInsertId();
    $cStmt->execute([$firstPostId, $parentCommentId, '林孽', 'admin@example.test', '', '感谢喜欢，欢迎常来坐坐。', 'approved', $now - 900, $now - 900]);

    // Sample links (with and without icon_url)
    $linkStmt = $pdo->prepare('INSERT INTO links(name, url, description, icon_url, sort_order, created_at, updated_at) VALUES(?,?,?,?,?,?,?)');
    $linkStmt->execute(['SBlog Extensions', 'https://github.com/jkjoy/SBlog-Extensions', 'Simple PHP Blog 官方扩展仓库，收录精选主题与插件。', '/logo.png', 1, $now, $now]);
    $linkStmt->execute(['零度笔记', 'https://example.test/zero', '单栏极简留白写作空间，记录日常阅读与设计思考。', '', 2, $now, $now]);
    $linkStmt->execute(['Internet Archive', 'https://archive.org', '保存互联网历史记忆的数字图书馆。', '', 3, $now, $now]);
    $linkStmt->execute(['极简设计周刊', 'https://example.test/weekly', '每周精选干净克制的网页排版、字体与独立博客案例分享。', '/favicon.png', 4, $now, $now]);

    return $pdo;
}

function zero_test_request(string $url): array
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'ignore_errors' => true,
            'timeout' => 10,
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    $statusLine = $http_response_header[0] ?? '';
    preg_match('/HTTP\/\S+\s+(\d+)/', $statusLine, $m);
    $status = (int)($m[1] ?? 0);
    return ['status' => $status, 'body' => (string)$body];
}

$args = array_slice($argv, 1);
if (($args[0] ?? '') === '--prepare') {
    $target = (string)($args[1] ?? '');
    zero_test_prepare($target);
    echo "Prepared Zero fixture at: {$target}\n";
    exit(0);
}

$keep = in_array('--keep', $args, true);
$fixtureDir = rtrim(sys_get_temp_dir(), '/\\') . '/sblog-zero-test-' . bin2hex(random_bytes(4));
$proc = null;

try {
    $pdo = zero_test_prepare($fixtureDir);

    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    zero_test_assert($sock !== false, 'Unable to allocate local test port.');
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int)substr((string)$name, strrpos((string)$name, ':') + 1);

    $cmd = [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $fixtureDir, $fixtureDir . '/router.php'];
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $descriptors, $pipes, $fixtureDir);
    zero_test_assert(is_resource($proc), 'Unable to start PHP built-in server.');

    $base = 'http://127.0.0.1:' . $port;
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        $probe = zero_test_request($base . '/');
        if ($probe['status'] === 200) {
            $ready = true;
            break;
        }
        usleep(100000);
    }
    zero_test_assert($ready, 'Local PHP server did not become ready.');

    $checks = [
        '/' => ['theme-zero', 'zero-sheet', 'zero-logo-svg', '完善 Zero 极简主题', 'zero-pin-badge', 'Next &gt;'],
        '/?p=2' => ['theme-zero', '第二页的旧日归档文章', '&lt; Previous'],
        '/?a=post&slug=zero-minimal-theme' => ['theme-zero', '完善 Zero 极简主题', '访客阿澈', 'comment-form', 'zero-lightbox'],
        '/?a=archives' => ['theme-zero', 'zero-archives', '完善 Zero 极简主题'],
        '/?a=tags' => ['theme-zero', 'tag-cloud'],
        '/?a=category&slug=essays' => ['theme-zero', '完善 Zero 极简主题'],
        '/?a=links' => ['theme-zero', 'friend-links', 'friend-link__avatar', 'SBlog Extensions', '零度笔记'],
        '/?a=page&slug=about' => ['theme-zero', '关于零度笔记'],
    ];

    foreach ($checks as $path => $needles) {
        $res = zero_test_request($base . $path);
        zero_test_assert($res['status'] === 200, "Expected HTTP 200 for {$path}, got {$res['status']}");
        foreach ($needles as $needle) {
            zero_test_assert(str_contains($res['body'], $needle), "Missing '{$needle}' in {$path}");
        }
        if ($path === '/') {
            zero_test_assert(!str_contains($res['body'], 'PASSWORD_EXCERPT_LEAK'), 'Password-protected excerpt leaked on home.');
            zero_test_assert(!str_contains($res['body'], 'PASSWORD_BODY_LEAK'), 'Password-protected body leaked on home.');
        }
        // Archives must NOT display pinned badge
        if ($path === '/?a=archives') {
            zero_test_assert(!str_contains($res['body'], 'zero-pin-badge'), 'Archives must stay chronological without pinned badges.');
        }
    }

    // Verify show_excerpt = 0 hides excerpts on home list
    $pdo->prepare('INSERT OR REPLACE INTO settings(name,value) VALUES(?,?)')
        ->execute(['theme_settings_zero', json_encode(['show_excerpt' => '0'], JSON_UNESCAPED_UNICODE)]);
    if (is_file($fixtureDir . '/cache/settings.php')) {
        @unlink($fixtureDir . '/cache/settings.php');
    }
    $compactHome = zero_test_request($base . '/');
    zero_test_assert($compactHome['status'] === 200, 'Expected HTTP 200 for compact home.');
    zero_test_assert(str_contains($compactHome['body'], 'zero-hide-excerpt'), 'Expected zero-hide-excerpt class when show_excerpt is 0.');
    zero_test_assert(str_contains($compactHome['body'], 'zero-post-list--compact'), 'Expected zero-post-list--compact class when show_excerpt is 0.');
    zero_test_assert(!str_contains($compactHome['body'], 'zero-post-excerpt'), 'Expected no post excerpts when show_excerpt is 0.');

    echo "Zero theme integration tests passed (" . (count($checks) + 1) . " scenarios verified).\n";
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    if (!$keep) {
        zero_test_remove_dir($fixtureDir);
    } else {
        echo "Kept fixture at: {$fixtureDir}\n";
    }
}
