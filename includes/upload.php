<?php
/**
 * File: includes/upload.php
 *
 * Nhận ảnh tải lên an toàn (mục 9.2): chỉ JPG, PNG, WEBP, tối đa 2 MB; kiểm tra kiểu thật
 * của file bằng finfo và getimagesize (không tin đuôi file hay Content-Type trình duyệt gửi);
 * đặt tên ngẫu nhiên; luôn vẽ lại ảnh bằng thư viện GD, việc này bỏ mọi dữ liệu lạ chèn trong
 * file và xóa thông tin EXIF (vị trí GPS của ảnh chụp điện thoại). Không vẽ lại được (máy chủ thiếu
 * GD, không hỗ trợ định dạng, không đủ bộ nhớ) thì từ chối ảnh, không bao giờ lưu nguyên file gốc.
 * Thư mục uploads/ có .htaccess chặn chạy mọi file không phải ảnh. Dùng cho ảnh đại diện
 * (Giai đoạn 3), ảnh nông sản, logo (Giai đoạn 5).
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** MIME được nhận → [đuôi file, mã IMAGETYPE_ của getimagesize] */
const UPLOAD_IMAGE_TYPES = [
    'image/jpeg' => ['jpg', IMAGETYPE_JPEG],
    'image/png'  => ['png', IMAGETYPE_PNG],
    'image/webp' => ['webp', IMAGETYPE_WEBP],
];

/** File của một ô input type="file"; null nếu người dùng không chọn file. */
function uploaded_file(string $field): ?array
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || !isset($f['error']) || is_array($f['error'])) {
        return null;
    }
    return (int)$f['error'] === UPLOAD_ERR_NO_FILE ? null : $f;
}

/**
 * Kiểm tra rồi lưu ảnh vào uploads/<thư mục>/, trả đường dẫn tương đối để ghi vào database,
 * ví dụ uploads/avatars/3f2a....jpg. Ảnh không hợp lệ thì ném BizError kèm lý do.
 *
 * $opts: max_bytes (mặc định theo config), max_dim (thu nhỏ cạnh dài nhất về số px này),
 *        check_uploaded (false chỉ dùng trong kiểm thử dòng lệnh, khi file không đến từ form).
 */
function upload_image(array $file, string $folder, array $opts = []): string
{
    if (!preg_match('/^[a-z0-9-]+$/', $folder)) {
        throw new InvalidArgumentException('Tên thư mục upload không hợp lệ');
    }
    $maxBytes = (int)($opts['max_bytes'] ?? config('upload.max_bytes', 2097152));
    $maxMb = rtrim(rtrim(number_format($maxBytes / 1048576, 1, ',', ''), '0'), ',');

    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE   => "Ảnh vượt quá dung lượng cho phép ($maxMb MB).",
            UPLOAD_ERR_FORM_SIZE  => "Ảnh vượt quá dung lượng cho phép ($maxMb MB).",
            UPLOAD_ERR_PARTIAL    => 'Ảnh tải lên bị gián đoạn, vui lòng thử lại.',
            UPLOAD_ERR_NO_FILE    => 'Vui lòng chọn ảnh.',
        ];
        throw new BizError($messages[$error] ?? 'Máy chủ chưa lưu được ảnh tải lên, vui lòng thử lại sau.');
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_file($tmp) || (($opts['check_uploaded'] ?? true) && !is_uploaded_file($tmp))) {
        throw new BizError('File tải lên không hợp lệ.');
    }
    $size = (int)filesize($tmp);
    if ($size <= 0) {
        throw new BizError('File ảnh rỗng.');
    }
    if ($size > $maxBytes) {
        throw new BizError("Ảnh vượt quá dung lượng cho phép ($maxMb MB).");
    }

    // Kiểu thật của file theo nội dung
    if (!class_exists('finfo')) {
        error_log('[upload] PHP thiếu extension fileinfo');
        throw new BizError('Máy chủ thiếu tiện ích kiểm tra file (fileinfo) nên chưa nhận ảnh.');
    }
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!isset(UPLOAD_IMAGE_TYPES[$mime])) {
        throw new BizError('Chỉ nhận ảnh JPG, PNG hoặc WEBP.');
    }
    [$ext, $imageType] = UPLOAD_IMAGE_TYPES[$mime];
    $info = @getimagesize($tmp);
    if (!is_array($info) || (int)$info[2] !== $imageType || (int)$info[0] < 1 || (int)$info[1] < 1) {
        throw new BizError('File không phải ảnh hợp lệ.');
    }
    [$width, $height] = [(int)$info[0], (int)$info[1]];
    if ($width * $height > (int)config('upload.max_pixels', 25000000)) {
        throw new BizError('Ảnh có độ phân giải quá lớn, hãy thu nhỏ ảnh rồi tải lại.');
    }

    $dir = APP_ROOT . '/uploads/' . $folder;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new BizError('Chưa tạo được thư mục lưu ảnh. Kiểm tra quyền ghi của thư mục uploads.');
    }
    if (!is_writable($dir)) {
        throw new BizError('Thư mục lưu ảnh chưa cho phép ghi. Kiểm tra quyền ghi của thư mục uploads.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = $dir . '/' . $name;

    upload_reencode($tmp, $dest, $mime, $width, $height, isset($opts['max_dim']) ? (int)$opts['max_dim'] : null);
    if (!is_file($dest) || (int)filesize($dest) === 0) {
        @unlink($dest);
        throw new BizError('Máy chủ chưa lưu được ảnh tải lên, vui lòng thử lại sau.');
    }
    @chmod($dest, 0644);
    return 'uploads/' . $folder . '/' . $name;
}

/**
 * Vẽ lại ảnh bằng GD (và thu nhỏ nếu cần) rồi ghi vào $dest. Ảnh mới không mang theo EXIF hay dữ liệu
 * chèn thêm của file gốc. Không làm được thì ném BizError nêu lý do, để upload_image() từ chối ảnh.
 */
function upload_reencode(string $src, string $dest, string $mime, int $w, int $h, ?int $maxDim): void
{
    $fn = [
        'image/jpeg' => ['imagecreatefromjpeg', 'imagejpeg'],
        'image/png'  => ['imagecreatefrompng', 'imagepng'],
        'image/webp' => ['imagecreatefromwebp', 'imagewebp'],
    ][$mime] ?? null;
    if (!function_exists('imagecreatetruecolor')) {
        error_log('[upload] PHP thiếu extension gd');
        throw new BizError('Máy chủ thiếu thư viện xử lý ảnh (GD) nên chưa nhận ảnh tải lên.');
    }
    if ($fn === null || !function_exists($fn[0]) || !function_exists($fn[1])) {
        throw new BizError('Máy chủ chưa xử lý được ảnh WEBP, hãy dùng ảnh JPG hoặc PNG.');
    }
    // Ảnh chụp điện thoại ghi hướng xoay trong EXIF; đọc trước khi giải nén để tính bộ nhớ
    $angle = 0;
    if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $exif = @exif_read_data($src);
        $angle = [3 => 180, 6 => -90, 8 => 90][(int)(is_array($exif) ? ($exif['Orientation'] ?? 1) : 1)] ?? 0;
    }
    [$nw, $nh] = [$w, $h];
    if ($maxDim !== null && $maxDim > 0 && max($w, $h) > $maxDim) {
        $ratio = $maxDim / max($w, $h);
        $nw = max(1, (int)round($w * $ratio));
        $nh = max(1, (int)round($h * $ratio));
    }
    $resize = $nw !== $w || $nh !== $h;

    // Mỗi điểm ảnh giải nén cần khoảng 5 byte: ảnh gốc, cộng ảnh thu nhỏ hoặc bản xoay nếu có.
    // Không đủ bộ nhớ thì từ chối ảnh, thay vì để PHP dừng giữa chừng với lỗi hết bộ nhớ.
    $need = $w * $h * 5 + (($resize || $angle !== 0) ? $nw * $nh * 5 : 0) + 8 * 1048576;
    $limit = upload_memory_limit();
    if ($limit > 0 && memory_get_usage() + $need > $limit) {
        throw new BizError('Ảnh có độ phân giải quá lớn để máy chủ xử lý, hãy thu nhỏ còn khoảng 3000 px chiều dài rồi tải lại.');
    }
    $img = @$fn[0]($src);
    if ($img === false) {
        throw new BizError('File ảnh bị hỏng hoặc không đọc được.');
    }
    // Thu nhỏ trước rồi mới xoay, để bản xoay chỉ có kích thước của ảnh đã thu nhỏ
    if ($resize) {
        $dst = imagecreatetruecolor($nw, $nh);
        if ($dst === false) {
            throw new BizError('Máy chủ chưa xử lý được ảnh này, vui lòng thử ảnh khác.');
        }
        if ($mime !== 'image/jpeg') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $img = $dst;                                   // ảnh gốc được giải phóng ở đây
    } elseif ($mime !== 'image/jpeg') {
        imagesavealpha($img, true);
    }
    if ($angle !== 0) {
        $rotated = imagerotate($img, $angle, 0);
        if ($rotated !== false) {
            $img = $rotated;
        }
    }
    switch ($mime) {
        case 'image/jpeg':
            $ok = @imagejpeg($img, $dest, 85);
            break;
        case 'image/png':
            $ok = @imagepng($img, $dest, 6);
            break;
        default:
            $ok = @imagewebp($img, $dest, 85);
    }
    if (!$ok) {
        @unlink($dest);
        throw new BizError('Máy chủ chưa lưu được ảnh tải lên, vui lòng thử lại sau.');
    }
}

function upload_memory_limit(): int
{
    $v = trim((string)ini_get('memory_limit'));
    if ($v === '' || $v === '-1') {
        return 0;
    }
    $n = (int)$v;
    $unit = strtolower(substr($v, -1));
    return $unit === 'g' ? $n * 1073741824 : ($unit === 'm' ? $n * 1048576 : ($unit === 'k' ? $n * 1024 : $n));
}

/** Xóa ảnh cũ. Chỉ xóa file đúng dạng do upload_image() tạo, nên không thể bị lợi dụng xóa file khác. */
function upload_delete(?string $relativePath): void
{
    if ($relativePath === null || !preg_match('#^uploads/[a-z0-9-]+/[a-f0-9]{32}\.(?:jpg|png|webp)$#', $relativePath)) {
        return;
    }
    $full = APP_ROOT . '/' . $relativePath;
    if (is_file($full)) {
        @unlink($full);
    }
}
