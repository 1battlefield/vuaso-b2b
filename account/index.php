<?php
/**
 * File: account/index.php
 * Mở thẳng thư mục account/ thì chuyển sang trang thông tin cá nhân (trang đó tự yêu cầu đăng nhập),
 * để Apache không liệt kê các file trong thư mục (lỗi "Index of").
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

redirect('account/profile.php');
