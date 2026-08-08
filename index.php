<?php
declare(strict_types=1);

/**
 * Todo — aplikasi daftar tugas yang elegan.
 * Single-file PHP + SQLite. Jalankan: php -S localhost:8000
 */

/* ---------------------------------------------------------------------------
 * Konfigurasi & Bootstrap
 * ------------------------------------------------------------------------ */

error_reporting(E_ALL);
ini_set('display_errors', '0');

define('DATA_DIR', __DIR__ . '/data');
define('DB_FILE', DATA_DIR . '/todo.sqlite');

if (!is_dir(DATA_DIR)) {
    mkdir(DATA_DIR, 0775, true);
}

session_start();

/* CSRF token */
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function csrf_ok(): bool {
    return isset($_POST['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
}

/* Escape HTML */
function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------------------------------------------------------------------------
 * Database
 * ------------------------------------------------------------------------ */

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS todos (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                title       TEXT    NOT NULL,
                done        INTEGER NOT NULL DEFAULT 0,
                created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
    }
    return $pdo;
}

/* ---------------------------------------------------------------------------
 * Handler aksi (POST / GET)
 * ------------------------------------------------------------------------ */

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'add':
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title !== '') {
                $stmt = db()->prepare('INSERT INTO todos (title) VALUES (:title)');
                $stmt->execute([':title' => mb_substr($title, 0, 500)]);
            }
            break;

        case 'toggle':
            if (isset($_POST['id'])) {
                $stmt = db()->prepare('UPDATE todos SET done = (CASE WHEN done THEN 0 ELSE 1 END), updated_at = datetime("now") WHERE id = :id');
                $stmt->execute([':id' => (int)$_POST['id']]);
            }
            break;

        case 'update':
            $title = trim((string)($_POST['title'] ?? ''));
            if (isset($_POST['id']) && $title !== '') {
                $stmt = db()->prepare('UPDATE todos SET title = :title, updated_at = datetime("now") WHERE id = :id');
                $stmt->execute([
                    ':title' => mb_substr($title, 0, 500),
                    ':id'    => (int)$_POST['id'],
                ]);
            }
            break;

        case 'delete':
            if (isset($_POST['id'])) {
                $stmt = db()->prepare('DELETE FROM todos WHERE id = :id');
                $stmt->execute([':id' => (int)$_POST['id']]);
            }
            break;

        case 'clear':
            db()->exec('DELETE FROM todos WHERE done = 1');
            break;
    }

    /* PRG: hindari submit ulang saat refresh */
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/'));
    exit;
}

/* ---------------------------------------------------------------------------
 * Query data
 * ------------------------------------------------------------------------ */

$filter  = $_GET['filter'] ?? 'all';
$query   = trim((string)($_GET['q'] ?? ''));
$allowed = ['all', 'active', 'done'];
if (!in_array($filter, $allowed, true)) {
    $filter = 'all';
}

$where  = [];
$params = [];

switch ($filter) {
    case 'active':
        $where[] = 'done = 0';
        break;
    case 'done':
        $where[] = 'done = 1';
        break;
}

if ($query !== '') {
    $where[]       = 'title LIKE :q';
    $params[':q']  = '%' . $query . '%';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = db()->prepare("SELECT * FROM todos $whereSql ORDER BY done ASC, created_at DESC, id DESC");
$stmt->execute($params);
$todos = $stmt->fetchAll();

$stmt       = db()->query('SELECT COUNT(*) AS total, COALESCE(SUM(done), 0) AS done FROM todos');
$counts     = $stmt->fetch();
$totalAll   = (int)$counts['total'];
$totalDone  = (int)$counts['done'];
$totalLeft  = $totalAll - $totalDone;

$title = $totalLeft . ' tugas aktif';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Todo — <?= e($title) ?></title>
<style>
    :root {
        --bg-1: #0f172a;
        --bg-2: #1e1b4b;
        --card: rgba(255, 255, 255, 0.06);
        --card-border: rgba(255, 255, 255, 0.1);
        --text: #e2e8f0;
        --text-dim: #94a3b8;
        --accent: #8b5cf6;
        --accent-2: #ec4899;
        --green: #34d399;
        --danger: #f87171;
        --radius: 16px;
        --shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
    }

    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
        min-height: 100vh;
        font-family: "Inter", "Segoe UI", system-ui, -apple-system, sans-serif;
        color: var(--text);
        background:
            radial-gradient(900px 500px at 15% -10%, rgba(139, 92, 246, 0.28), transparent 60%),
            radial-gradient(800px 500px at 100% 0%, rgba(236, 72, 153, 0.18), transparent 55%),
            radial-gradient(700px 600px at 50% 110%, rgba(52, 211, 153, 0.12), transparent 60%),
            linear-gradient(160deg, var(--bg-1), var(--bg-2));
        display: flex;
        justify-content: center;
        padding: 48px 20px 80px;
    }

    .app {
        width: 100%;
        max-width: 620px;
    }

    header {
        text-align: center;
        margin-bottom: 32px;
    }

    header .badge {
        display: inline-block;
        font-size: 12px;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: var(--accent-2);
        border: 1px solid rgba(236, 72, 153, 0.4);
        padding: 5px 14px;
        border-radius: 999px;
        margin-bottom: 14px;
        background: rgba(236, 72, 153, 0.08);
    }

    header h1 {
        font-size: 2.6rem;
        font-weight: 800;
        letter-spacing: -0.02em;
        background: linear-gradient(120deg, #c4b5fd, #f9a8d4, #6ee7b7);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
    }

    header p { color: var(--text-dim); margin-top: 8px; font-size: 0.95rem; }

    .card {
        background: var(--card);
        border: 1px solid var(--card-border);
        border-radius: var(--radius);
        box-shadow: var(--shadow);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        overflow: hidden;
    }

    /* Form tambah */
    .add-form { display: flex; gap: 10px; padding: 18px; border-bottom: 1px solid var(--card-border); }

    .add-form input[type="text"] {
        flex: 1;
        padding: 13px 16px;
        border-radius: 12px;
        border: 1px solid var(--card-border);
        background: rgba(15, 23, 42, 0.6);
        color: var(--text);
        font-size: 1rem;
        outline: none;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .add-form input[type="text"]::placeholder { color: var(--text-dim); }
    .add-form input[type="text"]:focus {
        border-color: var(--accent);
        box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.25);
    }

    .btn {
        padding: 13px 20px;
        border: none;
        border-radius: 12px;
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        color: white;
        background: linear-gradient(120deg, var(--accent), var(--accent-2));
        transition: transform 0.15s, box-shadow 0.2s, opacity 0.2s;
        box-shadow: 0 8px 20px rgba(139, 92, 246, 0.35);
    }

    .btn:hover { transform: translateY(-1px); box-shadow: 0 12px 26px rgba(139, 92, 246, 0.45); }
    .btn:active { transform: translateY(0); }
    .btn:disabled { opacity: 0.5; cursor: not-allowed; transform: none; }

    .btn-ghost {
        background: transparent;
        color: var(--text-dim);
        box-shadow: none;
        border: 1px solid var(--card-border);
    }
    .btn-ghost:hover { color: var(--text); box-shadow: none; border-color: rgba(255,255,255,0.25); }
    .btn-danger-ghost { background: transparent; color: var(--danger); box-shadow: none; border: 1px solid rgba(248,113,113,0.3); }
    .btn-danger-ghost:hover { background: rgba(248,113,113,0.1); box-shadow: none; }

    /* Toolbar filter */
    .toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        padding: 12px 18px;
        border-bottom: 1px solid var(--card-border);
        font-size: 0.85rem;
    }

    .filters { display: flex; gap: 6px; }

    .filters a {
        padding: 6px 13px;
        border-radius: 999px;
        color: var(--text-dim);
        text-decoration: none;
        transition: background 0.2s, color 0.2s;
        border: 1px solid transparent;
    }
    .filters a:hover { color: var(--text); background: rgba(255,255,255,0.06); }
    .filters a.active {
        color: white;
        background: linear-gradient(120deg, var(--accent), var(--accent-2));
        border-color: transparent;
    }

    .toolbar .count { margin-left: auto; color: var(--text-dim); }

    .search-bar { padding: 12px 18px; border-bottom: 1px solid var(--card-border); }
    .search-bar input {
        width: 100%;
        padding: 10px 14px;
        border-radius: 10px;
        border: 1px solid var(--card-border);
        background: rgba(15, 23, 42, 0.5);
        color: var(--text);
        font-size: 0.9rem;
        outline: none;
    }
    .search-bar input:focus { border-color: var(--accent); }

    /* Daftar tugas */
    ul.todos { list-style: none; }

    .todo {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 18px;
        border-bottom: 1px solid var(--card-border);
        transition: background 0.15s;
        animation: slide-in 0.25s ease both;
    }
    .todo:last-child { border-bottom: none; }
    .todo:hover { background: rgba(255, 255, 255, 0.03); }

    @keyframes slide-in {
        from { opacity: 0; transform: translateY(-6px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .todo .text {
        flex: 1;
        font-size: 1.02rem;
        line-height: 1.4;
        word-break: break-word;
        cursor: pointer;
        transition: color 0.2s;
    }
    .todo.done .text { color: var(--text-dim); text-decoration: line-through; text-decoration-color: rgba(148, 163, 184, 0.5); }

    .todo .meta { font-size: 0.72rem; color: var(--text-dim); margin-top: 2px; display: block; }

    .todo .actions { display: flex; gap: 6px; opacity: 0; transition: opacity 0.15s; }
    .todo:hover .actions { opacity: 1; }

    .icon-btn {
        width: 32px; height: 32px;
        display: grid; place-items: center;
        border: none; border-radius: 9px;
        background: transparent;
        color: var(--text-dim);
        cursor: pointer;
        transition: background 0.15s, color 0.15s, transform 0.1s;
        font-size: 0.95rem;
    }
    .icon-btn:hover { background: rgba(255,255,255,0.08); color: var(--text); transform: scale(1.08); }
    .icon-btn.delete:hover { background: rgba(248,113,113,0.15); color: var(--danger); }

    /* Checkbox custom */
    .check {
        width: 24px; height: 24px;
        border-radius: 8px;
        border: 2px solid var(--text-dim);
        background: transparent;
        flex-shrink: 0;
        cursor: pointer;
        display: grid; place-items: center;
        transition: all 0.2s;
        color: transparent;
        font-size: 14px;
    }
    .todo.done .check {
        background: linear-gradient(120deg, var(--green), #10b981);
        border-color: transparent;
        color: #064e3b;
    }

    /* Edit mode */
    .todo .edit-form { flex: 1; display: flex; gap: 8px; }
    .todo .edit-form input {
        flex: 1;
        padding: 8px 12px;
        border-radius: 9px;
        border: 1px solid var(--accent);
        background: rgba(15, 23, 42, 0.7);
        color: var(--text);
        font-size: 1rem;
        outline: none;
    }

    /* Footer */
    .footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 14px 18px;
        font-size: 0.85rem;
        color: var(--text-dim);
        background: rgba(255,255,255,0.02);
        border-top: 1px solid var(--card-border);
    }

    /* Flash */
    .flash {
        margin-bottom: 14px;
        padding: 12px 16px;
        border-radius: 12px;
        font-size: 0.9rem;
        border: 1px solid rgba(52, 211, 153, 0.3);
        background: rgba(52, 211, 153, 0.08);
        color: var(--green);
        animation: slide-in 0.25s ease both;
    }

    .empty {
        text-align: center;
        padding: 48px 20px;
        color: var(--text-dim);
    }
    .empty .emoji { font-size: 2.4rem; display: block; margin-bottom: 10px; }

    @media (max-width: 480px) {
        body { padding: 24px 14px 60px; }
        header h1 { font-size: 2rem; }
        .todo .actions { opacity: 1; }
    }
</style>
</head>
<body>

<div class="app">
    <header>
        <span class="badge">Produktif hari ini</span>
        <h1>Todo</h1>
        <p>Rencanakan, kerjakan, selesaikan.</p>
    </header>

    <?php if ($flash): ?>
        <div class="flash"><?= e($flash) ?></div>
    <?php endif; ?>

    <div class="card">
        <form class="add-form" method="post" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="text" name="title" placeholder="Apa yang perlu kamu lakukan?" maxlength="500" required autofocus>
            <button class="btn" type="submit">Tambah</button>
        </form>

        <div class="toolbar">
            <nav class="filters">
                <a href="?filter=all"    class="<?= $filter === 'all' ? 'active' : '' ?>">Semua</a>
                <a href="?filter=active" class="<?= $filter === 'active' ? 'active' : '' ?>">Aktif</a>
                <a href="?filter=done"   class="<?= $filter === 'done' ? 'active' : '' ?>">Selesai</a>
            </nav>
            <span class="count"><?= $totalLeft ?> tersisa · <?= $totalAll ?> total</span>
        </div>

        <form class="search-bar" method="get" autocomplete="off">
            <input type="text" name="q" placeholder="Cari tugas…" value="<?= e($query) ?>">
            <input type="hidden" name="filter" value="<?= e($filter) ?>">
        </form>

        <?php if (!$todos): ?>
            <div class="empty">
                <?php if ($query !== ''): ?>
                    <span class="emoji">🔍</span>Tidak ada hasil untuk “<?= e($query) ?>”.
                <?php elseif ($filter === 'done'): ?>
                    <span class="emoji">🌱</span>Belum ada tugas yang selesai.
                <?php elseif ($filter === 'active'): ?>
                    <span class="emoji">✨</span>Semua tugas sudah selesai. Hebat!
                <?php else: ?>
                    <span class="emoji">🎯</span>Mulai dari yang kecil. Tambahkan tugas pertamamu.
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <ul class="todos">
            <?php foreach ($todos as $todo): ?>
                <?php $done = (bool)$todo['done']; ?>
                <li class="todo <?= $done ? 'done' : '' ?>" data-id="<?= (int)$todo['id'] ?>">
                    <form method="post" class="check-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= (int)$todo['id'] ?>">
                        <button class="check" type="submit" title="<?= $done ? 'Tandai belum selesai' : 'Tandai selesai' ?>">✓</button>
                    </form>

                    <div class="text">
                        <?= e($todo['title']) ?>
                        <span class="meta">Dibuat <?= e(date('d M Y H:i', strtotime($todo['created_at']))) ?></span>
                    </div>

                    <div class="actions">
                        <button class="icon-btn edit" title="Ubah">✎</button>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$todo['id'] ?>">
                            <button class="icon-btn delete" type="submit" title="Hapus">✕</button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($totalDone > 0): ?>
            <div class="footer">
                <span><?= $totalDone ?> tugas selesai</span>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="clear">
                    <button class="btn btn-danger-ghost" type="submit" onclick="return confirm('Hapus semua tugas yang sudah selesai?')">Bersihkan selesai</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const list = document.querySelector('ul.todos');
    if (!list) return;

    // Edit inline: klik tombol ✎ → ganti teks dengan form edit
    list.addEventListener('click', function (ev) {
        const btn = ev.target.closest('.icon-btn.edit');
        if (!btn) return;

        const li = btn.closest('.todo');
        const textBox = li.querySelector('.text');
        const title = textBox.childNodes[0].nodeValue.trim();

        const form = document.createElement('form');
        form.method = 'post';
        form.className = 'edit-form';

        const csrf = document.createElement('input');
        csrf.type = 'hidden';
        csrf.name = 'csrf';
        csrf.value = <?= json_encode($_SESSION['csrf']) ?>;

        const action = document.createElement('input');
        action.type = 'hidden';
        action.name = 'action';
        action.value = 'update';

        const id = document.createElement('input');
        id.type = 'hidden';
        id.name = 'id';
        id.value = li.dataset.id;

        const input = document.createElement('input');
        input.type = 'text';
        input.name = 'title';
        input.value = title;
        input.maxLength = 500;
        input.required = true;

        const save = document.createElement('button');
        save.type = 'submit';
        save.className = 'btn';
        save.textContent = 'Simpan';

        form.appendChild(csrf);
        form.appendChild(action);
        form.appendChild(id);
        form.appendChild(input);
        form.appendChild(save);

        textBox.replaceWith(form);
        input.focus();
        input.setSelectionRange(input.value.length, input.value.length);
    });

    // Double-click pada teks juga memicu edit
    list.addEventListener('dblclick', function (ev) {
        const textBox = ev.target.closest('.text');
        if (textBox) {
            const btn = textBox.closest('.todo').querySelector('.icon-btn.edit');
            if (btn) btn.click();
        }
    });
})();
</script>

</body>
</html>
