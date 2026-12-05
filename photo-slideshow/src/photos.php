<?php
declare(strict_types=1);

const ALLOWED_TYPES = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'];
const MAX_PIXELS = 25_000_000;
const MAX_EDGE = 1920;

function max_file_bytes(): int { return (int) env('MAX_FILE_MB', '5') * 1024 * 1024; }
function max_files(): int { return (int) env('MAX_FILES', '5'); }
function slide_seconds(): int { return max(2, (int) env('SLIDE_SECONDS', '6')); }
function photo_dir(): string { return env('PHOTO_DIR') ?: ROOT . '/storage/photos'; }

/** Turn PHP's nested $_FILES['photos'] into a flat list, ignoring empty slots. */
function uploaded_list(array $field): array
{
    $out = [];
    foreach ((array) ($field['error'] ?? []) as $i => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        $out[] = [
            'name' => (string) ((array) $field['name'])[$i],
            'tmp' => (string) ((array) $field['tmp_name'])[$i],
            'size' => (int) ((array) $field['size'])[$i],
            'error' => (int) $error,
        ];
    }
    return $out;
}

/** Returns an error message, or null if the file is acceptable. Never trusts the name or browser MIME type. */
function validate_image(string $path, int $size, string $label): ?string
{
    if ($size > max_file_bytes()) return "$label is larger than " . env('MAX_FILE_MB', '5') . ' MB.';
    if ($size === 0) return "$label is empty.";
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!isset(ALLOWED_TYPES[$mime])) return "$label is not a JPG, PNG or WEBP image.";
    $info = @getimagesize($path);
    if (!$info) return "$label is damaged or not an image.";
    if ($info[0] * $info[1] > MAX_PIXELS) return "$label has too many pixels (limit 25 megapixels).";
    return null;
}

/**
 * Re-encodes the image as a new JPEG. This drops EXIF data (including GPS location)
 * and anything hidden in the original file.
 */
function store_image(string $path): string
{
    ini_set('memory_limit', '384M');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $src = @(ALLOWED_TYPES[$mime])($path);
    if (!$src) throw new InvalidArgumentException('One of the images could not be read.');

    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $o = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) $src = imagerotate($src, $angle, 0);
    }

    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, MAX_EDGE / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $name = bin2hex(random_bytes(16)) . '.jpg';
    if (!is_dir(photo_dir())) mkdir(photo_dir(), 0750, true);
    if (!imagejpeg($dst, photo_dir() . '/' . $name, 85)) throw new RuntimeException('Could not save the photo.');
    return $name;
}

/**
 * Saves the new photos and queues them (plus earlier ones) for the display.
 * The named lock makes batch ids become visible in increasing order, so a
 * display that has seen id N can never miss an id below N that commits late.
 */
function create_batch(int $visitorId, array $filenames): int
{
    return with_lock('queue', function () use ($visitorId, $filenames) {
        db()->beginTransaction();
        try {
            $limit = max(0, (int) env('MAX_PREVIOUS', '20'));
            $previous = query("SELECT id FROM photos WHERE visitor_id = ? AND status = 'visible' ORDER BY id DESC LIMIT $limit",
                [$visitorId])->fetchAll(PDO::FETCH_COLUMN);

            query('INSERT INTO batches (visitor_id) VALUES (?)', [$visitorId]);
            $batchId = (int) db()->lastInsertId();
            $position = 0;
            $link = db()->prepare('INSERT INTO batch_photos (batch_id, photo_id, position, is_new) VALUES (?, ?, ?, ?)');
            foreach ($filenames as $name) {
                query('INSERT INTO photos (visitor_id, filename) VALUES (?, ?)', [$visitorId, $name]);
                $link->execute([$batchId, (int) db()->lastInsertId(), $position++, 1]);
            }
            foreach ($previous as $photoId) {
                $link->execute([$batchId, $photoId, $position++, 0]);
            }
            db()->commit();
            return $batchId;
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
    });
}

/**
 * The next upload the display should play after batch $after.
 * $after < 0 means "display just started": skip anything older than 10 minutes.
 */
function next_batch(int $after): array
{
    if ($after < 0) {
        $after = (int) query('SELECT COALESCE(MAX(id), 0) FROM batches WHERE created_at < NOW() - INTERVAL 10 MINUTE')->fetchColumn();
    }
    $batch = query('SELECT b.id, v.name FROM batches b JOIN visitors v ON v.id = b.visitor_id WHERE b.id > ? ORDER BY b.id LIMIT 1',
        [$after])->fetch();
    if (!$batch) return ['cursor' => $after, 'batch' => null];

    $photos = query("SELECT p.id, bp.is_new FROM batch_photos bp JOIN photos p ON p.id = bp.photo_id
        WHERE bp.batch_id = ? AND p.status = 'visible' ORDER BY bp.position", [$batch['id']])->fetchAll();
    return [
        'cursor' => (int) $batch['id'],
        'batch' => [
            'name' => $batch['name'],
            'photos' => array_map(fn($p) => ['id' => (int) $p['id'], 'isNew' => (bool) $p['is_new']], $photos),
        ],
    ];
}

function delete_photo(int $photoId): void
{
    $name = query('SELECT filename FROM photos WHERE id = ?', [$photoId])->fetchColumn();
    if ($name === false) return;
    query('DELETE FROM photos WHERE id = ?', [$photoId]);
    @unlink(photo_dir() . '/' . $name);
}

/** Removes the visitor, their photos, devices and queue entries. */
function delete_visitor(int $visitorId): void
{
    foreach (query('SELECT id FROM photos WHERE visitor_id = ?', [$visitorId])->fetchAll(PDO::FETCH_COLUMN) as $id) {
        delete_photo((int) $id);
    }
    query('DELETE FROM visitors WHERE id = ?', [$visitorId]);
}

function purge_old(int $days): int
{
    $ids = query('SELECT id FROM photos WHERE created_at < NOW() - INTERVAL ' . $days . ' DAY')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) delete_photo((int) $id);
    query('DELETE FROM visitors WHERE created_at < NOW() - INTERVAL ' . $days . ' DAY
        AND id NOT IN (SELECT visitor_id FROM photos)');
    query('DELETE FROM rate_hits WHERE created_at < NOW() - INTERVAL 1 DAY');
    return count($ids);
}
