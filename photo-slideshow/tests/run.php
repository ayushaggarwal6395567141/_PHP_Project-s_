<?php
// End-to-end tests: starts PHP's built-in server against a throwaway database.
// Usage: php tests/run.php   (needs DB settings in .env, plus pdo_mysql, gd, curl)
declare(strict_types=1);

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/slideshow_test_' . getmypid();
mkdir($tmp . '/photos', 0777, true);
foreach ([
    'DB_NAME' => 'photo_slideshow_test', 'PHOTO_DIR' => $tmp . '/photos', 'ADMIN_PASSWORD' => 'test-admin',
    'DISPLAY_KEY' => 'test-display', 'MAX_FILE_MB' => '1', 'MAX_FILES' => '3', 'MAX_PREVIOUS' => '20',
    'UPLOADS_PER_10_MIN' => '1000', 'PHP_CLI_SERVER_WORKERS' => '8',
] as $k => $v) putenv("$k=$v");

require $root . '/src/bootstrap.php';
require $root . '/src/photos.php';

$server = new PDO(sprintf('mysql:host=%s;port=%s', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306')),
    env('DB_USER', 'root'), env('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec('DROP DATABASE IF EXISTS photo_slideshow_test');
$server->exec('CREATE DATABASE photo_slideshow_test CHARACTER SET utf8mb4');
db()->exec(file_get_contents($root . '/sql/schema.sql'));

$base = 'http://127.0.0.1:8765/';
$proc = proc_open([PHP_BINARY, '-d', 'upload_max_filesize=2M', '-d', 'post_max_size=8M', '-S', '127.0.0.1:8765', '-t', "$root/public"],
    [1 => ['file', "$tmp/server.log", 'a'], 2 => ['file', "$tmp/server.log", 'a']], $pipes);
usleep(800_000);

$passed = $failed = 0;
function check(bool $ok, string $name): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . "\n";
}

/** A tiny browser: its own cookie jar, follows redirects. */
class Client
{
    public CurlHandle $ch;
    public function __construct(private string $base)
    {
        $this->ch = curl_init();
        curl_setopt_array($this->ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEFILE => '']);
    }
    public function get(string $path): array
    {
        curl_setopt_array($this->ch, [CURLOPT_URL => $this->base . $path, CURLOPT_HTTPGET => true]);
        $body = (string) curl_exec($this->ch);
        return [curl_getinfo($this->ch, CURLINFO_RESPONSE_CODE), $body];
    }
    public function csrf(string $page = 'index.php'): string
    {
        preg_match('/name="csrf" value="([0-9a-f]+)"/', $this->get($page)[1], $m);
        return $m[1] ?? '';
    }
    public function prepare(string $path, array $fields): void
    {
        $multipart = (bool) array_filter($fields, fn($v) => $v instanceof CURLFile);
        curl_setopt_array($this->ch, [CURLOPT_URL => $this->base . $path, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $multipart ? $fields : http_build_query($fields)]);
    }
    public function post(string $path, array $fields): array
    {
        $this->prepare($path, $fields);
        $body = (string) curl_exec($this->ch);
        return [curl_getinfo($this->ch, CURLINFO_RESPONSE_CODE), $body];
    }
    public function upload(array $files, array $extra = []): array
    {
        $fields = ['csrf' => $this->csrf(), 'consent' => '1'] + $extra;
        foreach ($files as $i => $f) $fields["photos[$i]"] = new CURLFile($f);
        return $this->post('upload.php', $fields);
    }
}

function count_rows(string $table): int { return (int) query("SELECT COUNT(*) FROM $table")->fetchColumn(); }

$jpg = "$tmp/a.jpg";
$img = imagecreatetruecolor(2400, 1200);
imagefill($img, 0, 0, imagecolorallocate($img, 30, 120, 200));
imagejpeg($img, $jpg);
// Insert a fake EXIF block so we can prove metadata is removed.
$raw = file_get_contents($jpg);
$exif = "Exif\0\0SECRET-GPS-LOCATION";
file_put_contents($jpg, substr($raw, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($raw, 2));
$fake = "$tmp/fake.jpg";
file_put_contents($fake, '<?php echo "not a photo"; ?>');
$big = "$tmp/big.jpg";
file_put_contents($big, file_get_contents($jpg) . str_repeat('x', 1_200_000));

try {
    echo "Validation\n";
    $a = new Client($base);
    [, $body] = $a->post('upload.php', ['csrf' => $a->csrf(), 'name' => 'Asha']);
    check(str_contains($body, 'consent'), 'upload without consent is refused');
    [, $body] = $a->upload([$fake], ['name' => 'Asha']);
    check(str_contains($body, 'is not a JPG'), 'a script renamed to .jpg is refused');
    [, $body] = $a->upload([$big], ['name' => 'Asha']);
    check(str_contains($body, 'larger than 1 MB'), 'file over the size limit is refused');
    [, $body] = $a->upload([$jpg, $jpg, $jpg, $jpg], ['name' => 'Asha']);
    check(str_contains($body, 'at most 3'), 'too many files are refused');
    [, $body] = $a->upload([$jpg, $fake], ['name' => 'Asha']);
    check(count_rows('photos') === 0, 'one bad file rejects the whole upload');
    [, $body] = $a->upload([$jpg], ['name' => '   ']);
    check(str_contains($body, 'Enter your name'), 'blank name is refused');
    [$status] = $a->post('upload.php', ['consent' => '1', 'name' => 'Asha']);
    check($status === 403, 'missing CSRF token is refused');
    [, $body] = $a->post('upload.php', ['csrf' => $a->csrf(), 'junk' => str_repeat('x', 9_000_000)]);
    check(str_contains($body, 'too large'), 'request over post_max_size gives a clear message');

    echo "Upload and returning visitor\n";
    [, $body] = $a->upload([$jpg], ['name' => 'Asha']);
    preg_match('/class="code">([A-Z0-9-]{9})</', $body, $m);
    $code = $m[1] ?? '';
    check($code !== '', 'new visitor is shown a return code');
    $file = glob("$tmp/photos/*.jpg")[0] ?? '';
    check($file && !str_contains(file_get_contents($file), 'SECRET-GPS'), 'EXIF metadata is stripped');
    check($file && getimagesize($file)[0] === 1920, 'large photo is resized to 1920px');
    $a->upload([$jpg]);
    check(count_rows('visitors') === 1, 'same device is recognised without a name');
    $second = next_batch(next_batch(0)['cursor'])['batch'];
    check(count($second['photos']) === 2 && $second['photos'][0]['isNew'] && !$second['photos'][1]['isNew'],
        'return visit plays new photo then previous photo');

    $b = new Client($base);
    $b->upload([$jpg], ['name' => 'Someone Else', 'return_code' => strtolower($code)]);
    check(count_rows('visitors') === 1, 'return code identifies the visitor on another device');
    [, $body] = (new Client($base))->upload([$jpg], ['name' => 'X', 'return_code' => 'ZZZZ-ZZZZ']);
    check(str_contains($body, 'not recognised'), 'wrong return code is refused');
    $c = new Client($base);
    $c->upload([$jpg], ['name' => 'Asha']);
    check(count_rows('visitors') === 2, 'same name alone does NOT give access to earlier photos');
    $s = new Client($base);
    $s->upload([$jpg], ['name' => 'Kiosk', 'shared' => '1']);
    check(!str_contains($s->get('index.php')[1], 'Welcome back'), 'shared device is not remembered');

    $s->get('index.php'); // the next person opens the upload page on the same kiosk
    check(!str_contains($s->get('my.php')[1], "Kiosk's photos"), 'next person on a shared device cannot see my photos');

    echo "Privacy\n";
    $id = (int) query('SELECT MIN(id) FROM photos')->fetchColumn();
    check((new Client($base))->get("photo.php?id=$id")[0] === 404, 'strangers cannot fetch a photo');
    check($c->get("photo.php?id=$id")[0] === 404, 'another visitor cannot fetch my photo');
    $c->post('my.php', ['csrf' => $c->csrf('my.php'), 'action' => 'delete', 'photo_id' => $id]);
    check((bool) query('SELECT 1 FROM photos WHERE id = ?', [$id])->fetch(), 'another visitor cannot delete my photo');
    check((new Client($base))->get('api/next.php')[0] === 403, 'queue API needs a registered display');

    $screen = new Client($base);
    $screen->post('display.php', ['csrf' => $screen->csrf('display.php'), 'key' => 'test-display']);
    [$status, $json] = $screen->get('api/next.php?after=-1');
    check($status === 200 && json_decode($json, true)['batch']['name'] === 'Asha', 'display receives the oldest waiting upload');
    check($screen->get("photo.php?id=$id")[0] === 200, 'display can fetch a visible photo');

    $staff = new Client($base);
    $staff->post('admin.php', ['csrf' => $staff->csrf('admin.php'), 'action' => 'login', 'password' => 'test-admin']);
    $staff->post('admin.php', ['csrf' => $staff->csrf('admin.php'), 'action' => 'hide', 'photo_id' => $id]);
    check($screen->get("photo.php?id=$id")[0] === 404, 'hidden photo disappears from the display');
    $ids = array_column(next_batch(0)['batch']['photos'], 'id');
    check(!in_array($id, $ids, true), 'hidden photo is left out of the queue');

    echo "Concurrent uploads\n";
    $before = count_rows('batches');
    $cursor = (int) query('SELECT MAX(id) FROM batches')->fetchColumn();
    $multi = curl_multi_init();
    $clients = [];
    for ($i = 0; $i < 8; $i++) {
        $cl = new Client($base);
        $cl->prepare('upload.php', ['csrf' => $cl->csrf(), 'consent' => '1', 'name' => "P$i", 'photos[0]' => new CURLFile($jpg)]);
        curl_multi_add_handle($multi, $cl->ch);
        $clients[] = $cl;
    }
    do { curl_multi_exec($multi, $running); curl_multi_select($multi); } while ($running);
    check(count_rows('batches') === $before + 8, '8 simultaneous uploads are all queued');
    $names = [];
    while (($n = next_batch($cursor))['batch']) { $names[] = $n['batch']['name']; $cursor = $n['cursor']; }
    sort($names);
    check($names === ['P0', 'P1', 'P2', 'P3', 'P4', 'P5', 'P6', 'P7'], 'display walks through each of them exactly once');

    echo "Deletion and retention\n";
    $a->post('my.php', ['csrf' => $a->csrf('my.php'), 'action' => 'delete_all']);
    check(!query("SELECT 1 FROM visitors v JOIN photos p ON p.visitor_id = v.id WHERE v.id = 1")->fetch(), '"delete everything" removes photos');
    check(count(glob("$tmp/photos/*.jpg")) === count_rows('photos'), 'files on disk match rows in the database');
    query('UPDATE photos SET created_at = NOW() - INTERVAL 40 DAY');
    purge_old(30);
    check(count_rows('photos') === 0 && !glob("$tmp/photos/*.jpg"), 'retention purge removes old photos and files');
} finally {
    proc_terminate($proc);
}

echo "\n$passed passed, $failed failed\n";
if ($failed) echo "Server log: $tmp/server.log\n";
exit($failed ? 1 : 0);
