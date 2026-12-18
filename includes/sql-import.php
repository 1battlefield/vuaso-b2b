<?php
/**
 * File: includes/sql-import.php
 *
 * Chạy một file .sql bằng PDO (trình cài đặt install/ dùng để nạp database.sql, init.sql,
 * seed.sql trên hosting, thay cho việc import bằng phpMyAdmin). Bộ tách câu lệnh hiểu chuỗi
 * trong nháy đơn, nháy kép, tên trong dấu `...` và ba kiểu chú thích (hai gạch ngang, dấu thăng,
 * khối gạch chéo và sao), nên dấu chấm phẩy nằm trong chuỗi hay chú thích không làm cắt sai câu lệnh.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Tách nội dung file SQL thành danh sách câu lệnh (đã bỏ chú thích). */
function sql_split(string $sql): array
{
    if (str_starts_with($sql, "\xEF\xBB\xBF")) {
        $sql = substr($sql, 3);                       // bỏ BOM nếu file được lưu bằng Notepad
    }
    $statements = [];
    $buf = '';
    $len = strlen($sql);
    $quote = '';                                      // '', "'", '"' hoặc '`'
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($quote !== '') {
            $buf .= $c;
            if ($c === '\\' && $quote !== '`' && $next !== '') {
                $buf .= $next;                        // ký tự được thoát, ví dụ \'
                $i++;
            } elseif ($c === $quote) {
                if ($next === $quote) {               // hai dấu nháy liền nhau = một dấu nháy trong chuỗi
                    $buf .= $next;
                    $i++;
                } else {
                    $quote = '';
                }
            }
            continue;
        }

        if ($c === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {
            $eol = strpos($sql, "\n", $i);
            $i = $eol === false ? $len : $eol;
            $buf .= "\n";
            continue;
        }
        if ($c === '#') {
            $eol = strpos($sql, "\n", $i);
            $i = $eol === false ? $len : $eol;
            $buf .= "\n";
            continue;
        }
        if ($c === '/' && $next === '*') {
            $end = strpos($sql, '*/', $i + 2);
            if ($i + 2 < $len && $sql[$i + 2] === '!') {
                // Chú thích thực thi của MySQL (/*! ... */): giữ phần bên trong
                $buf .= preg_replace('/^\d{5}/', '', substr($sql, $i + 3, ($end === false ? $len : $end) - $i - 3));
            } else {
                $buf .= ' ';
            }
            $i = $end === false ? $len : $end + 1;
            continue;
        }
        if ($c === "'" || $c === '"' || $c === '`') {
            $quote = $c;
            $buf .= $c;
            continue;
        }
        if ($c === ';') {
            $stmt = trim($buf);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buf = '';
            continue;
        }
        $buf .= $c;
    }
    $stmt = trim($buf);
    if ($stmt !== '') {
        $statements[] = $stmt;
    }
    return $statements;
}

/**
 * Chạy lần lượt các câu lệnh của một file. Câu SELECT (như câu kiểm tra phiên bản đầu
 * database.sql) được đọc hết kết quả để kết nối sẵn sàng cho câu tiếp theo.
 * Lỗi thì ném RuntimeException ghi rõ file và số thứ tự câu lệnh. Trả số câu đã chạy.
 */
function sql_import_file(PDO $pdo, string $path): int
{
    $sql = @file_get_contents($path);
    if ($sql === false) {
        throw new RuntimeException('Không đọc được file ' . basename($path));
    }
    $count = 0;
    foreach (sql_split($sql) as $index => $stmt) {
        try {
            if (preg_match('/^(SELECT|SHOW|WITH)\b/i', $stmt)) {
                $st = $pdo->query($stmt);
                if ($st !== false) {
                    $st->fetchAll();
                    $st->closeCursor();
                }
            } else {
                $pdo->exec($stmt);
            }
        } catch (PDOException $e) {
            throw new RuntimeException(
                sprintf('File %s, câu lệnh thứ %d: %s', basename($path), $index + 1, $e->getMessage()),
                (int)($e->errorInfo[1] ?? 0),
                $e
            );
        }
        $count++;
    }
    return $count;
}
