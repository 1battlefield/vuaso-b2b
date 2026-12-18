<?php
/**
 * File: auth/index.php
 * Mở thẳng thư mục auth/ thì chuyển sang trang đăng nhập, để Apache không liệt kê các file trong
 * thư mục (lỗi "Index of"). Người đã đăng nhập được trang đăng nhập chuyển tiếp về bảng điều khiển.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

redirect('auth/login.php');
