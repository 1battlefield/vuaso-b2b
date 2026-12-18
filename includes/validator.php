<?php
/**
 * File: includes/validator.php
 *
 * Kiểm tra dữ liệu đầu vào ở server (mục 9.2: kiểm tra ở trình duyệt chỉ để tiện cho
 * người dùng, server mới là nơi quyết định). Mỗi trường khai báo một chuỗi quy tắc:
 *
 *   $v = new Validator($_POST);
 *   $v->field('email', 'email', 'required|email|max:191')
 *     ->field('province_id', 'tỉnh/thành', 'required|pick|int|exists:provinces,id');
 *   if ($v->fails()) { $errors = $v->errors(); } else { $data = $v->data(); }
 *
 * Quy tắc: required, pick (thông báo "Vui lòng chọn"), nullable (rỗng thành NULL), raw (không cắt
 * khoảng trắng), text (gộp khoảng trắng, bỏ ký tự điều khiển), multiline, min:n, max:n, between:a,b,
 * maxbytes:n, email, phone, tax_code, person_name, int, gte:n, lte:n, in:a,b,c, same:truong,
 * different:truong, exists:bang,cot, password.
 * Giá trị trả về đã được chuẩn hóa (email chữ thường, số điện thoại chỉ còn chữ số, int thành số nguyên).
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

final class Validator
{
    /** @var array<string, mixed> */
    private $input;
    /** @var array<string, string> */
    private $errors = [];
    /** @var array<string, mixed> */
    private $data = [];

    public function __construct(array $input)
    {
        $this->input = $input;
    }

    public function field(string $name, string $label, string $rules): self
    {
        $list = array_values(array_filter(explode('|', $rules), 'strlen'));
        $raw = $this->input[$name] ?? '';
        if (!is_string($raw)) {
            $this->errors[$name] = self::ucfirst($label) . ' không hợp lệ.';
            return $this;
        }
        $value = in_array('raw', $list, true) ? $raw : trim($raw);

        if (!is_utf8($value)) {
            $this->errors[$name] = self::ucfirst($label) . ' chứa ký tự không hợp lệ.';
            return $this;
        }
        if ($value === '') {
            if (in_array('required', $list, true)) {
                $verb = in_array('pick', $list, true) ? 'chọn' : 'nhập';
                $this->errors[$name] = "Vui lòng $verb $label.";
            } else {
                $this->data[$name] = in_array('nullable', $list, true) ? null : '';
            }
            return $this;
        }

        foreach ($list as $rule) {
            $parts = explode(':', $rule, 2);
            $error = $this->apply($parts[0], $parts[1] ?? '', $value, $label);
            if ($error !== null) {
                $this->errors[$name] = $error;
                return $this;
            }
        }
        $this->data[$name] = $value;
        return $this;
    }

    /** Áp một quy tắc; có thể chuẩn hóa $value. Trả thông báo lỗi hoặc null. */
    private function apply(string $rule, string $arg, &$value, string $label): ?string
    {
        $L = self::ucfirst($label);
        switch ($rule) {
            case 'required':
            case 'pick':
            case 'nullable':
            case 'raw':
                return null;

            case 'text':
                $value = clean_text((string)$value);
                return $value === '' ? "Vui lòng nhập $label." : null;

            case 'multiline':
                $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$value) ?? '');
                return null;

            case 'min':
                return str_length((string)$value) < (int)$arg ? "$L phải có ít nhất $arg ký tự." : null;

            case 'max':
                return str_length((string)$value) > (int)$arg ? "$L tối đa $arg ký tự." : null;

            case 'between':
                [$a, $b] = array_map('intval', explode(',', $arg . ',0'));
                $n = str_length((string)$value);
                return ($n < $a || $n > $b) ? "$L phải dài từ $a đến $b ký tự." : null;

            case 'maxbytes':
                return strlen((string)$value) > (int)$arg ? "$L quá dài." : null;

            case 'email':
                $value = normalize_email((string)$value);
                return filter_var($value, FILTER_VALIDATE_EMAIL) === false ? "$L không hợp lệ." : null;

            case 'phone':
                // Di động 10 số (03, 05, 07, 08, 09) hoặc cố định 11 số (02...)
                $value = normalize_phone((string)$value);
                return preg_match('/^0(?:[35789]\d{8}|2\d{9})$/', $value) ? null
                    : "$L không đúng định dạng, ví dụ 0912345678.";

            case 'tax_code':
                return preg_match('/^\d{10}(?:-\d{3})?$/', (string)$value) ? null
                    : "$L gồm 10 chữ số; chi nhánh thêm -XXX, ví dụ 0312345678-001.";

            case 'person_name':
                $value = clean_text((string)$value);
                return preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'\\-]*$/u", $value) ? null
                    : "$L chỉ gồm chữ cái và khoảng trắng.";

            case 'int':
                if (!preg_match('/^\d{1,10}$/', (string)$value)) {
                    return "$L không hợp lệ.";
                }
                $value = (int)$value;
                return null;

            case 'gte':
                return (int)$value < (int)$arg ? "$L phải từ $arg trở lên." : null;

            case 'lte':
                return (int)$value > (int)$arg ? "$L tối đa là $arg." : null;

            case 'in':
                return in_array((string)$value, explode(',', $arg), true) ? null : "$L không hợp lệ.";

            case 'same':
                $other = $this->input[$arg] ?? null;
                return is_string($other) && hash_equals($other, (string)$value) ? null : "$L không khớp.";

            case 'different':
                $other = $this->input[$arg] ?? null;
                return is_string($other) && $other === (string)$value ? "$L phải khác giá trị cũ." : null;

            case 'exists':
                [$table, $column] = array_pad(explode(',', $arg), 2, 'id');
                if (!preg_match('/^[a-z_]+$/', $table) || !preg_match('/^[a-z_]+$/', $column)) {
                    throw new InvalidArgumentException('Tên bảng/cột không hợp lệ trong quy tắc exists');
                }
                $found = db_one(db(), "SELECT 1 FROM `$table` WHERE `$column` = ? LIMIT 1", [$value]);
                return $found === false ? "$L không tồn tại." : null;

            case 'password':
                $min = (int)config('security.password_min', 8);
                if (str_length((string)$value) < $min) {
                    return "$L phải có ít nhất $min ký tự.";
                }
                // bcrypt chỉ dùng 72 byte đầu; dài hơn thì báo để người dùng không lầm là phần sau có tác dụng
                return strlen((string)$value) > 72 ? "$L tối đa 72 byte (khoảng 72 ký tự không dấu)." : null;
        }
        throw new InvalidArgumentException("Quy tắc kiểm tra không tồn tại: $rule");
    }

    public function addError(string $field, string $message): self
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** Dữ liệu đã kiểm tra và chuẩn hóa. */
    public function data(): array
    {
        return $this->data;
    }

    private static function ucfirst(string $s): string
    {
        if ($s === '' || !function_exists('mb_substr')) {
            return ucfirst($s);
        }
        return mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($s, 1, null, 'UTF-8');
    }
}
