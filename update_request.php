<?php
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'CskhService.php';

// 1. Kiểm tra phiên đăng nhập Admin/Staff & CSRF Token
if (!isset($_SESSION['admin_id'])) {
    jsonResponse(['status' => 'unauthorized', 'message' => 'Phiên đăng nhập đã hết hạn!'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
}

requireCsrfToken();

$requestCode  = trim($_POST['request_code'] ?? '');
$status       = trim($_POST['status'] ?? '');
$replyContent = trim($_POST['reply'] ?? '');
$adminId      = (int)$_SESSION['admin_id'];
$adminRole    = $_SESSION['admin_role'] ?? 'staff';

$service = new CskhService();
if (empty($requestCode) || !$service->isValidRequestStatus($status)) {
    jsonResponse(['status' => 'error', 'message' => 'Dữ liệu cập nhật hoặc trạng thái không hợp lệ!'], 422);
}

if (mb_strlen($replyContent, 'UTF-8') > 3000) {
    jsonResponse(['status' => 'error', 'message' => 'Nội dung phản hồi không được vượt quá 3000 ký tự!'], 422);
}

$conn->begin_transaction();
try {
    // Khóa dòng yêu cầu trong transaction để tránh race condition
    $stmt = $conn->prepare("SELECT request_id, status FROM contact_requests WHERE request_code = ? FOR UPDATE");
    $stmt->bind_param("s", $requestCode);
    $stmt->execute();
    $req = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$req) {
        $conn->rollback();
        jsonResponse(['status' => 'error', 'message' => 'Không tìm thấy yêu cầu này trong hệ thống!'], 404);
    }

    $requestId     = (int)$req['request_id'];
    $currentStatus = $req['status'];

    // Kiểm tra quy trình chuyển trạng thái hợp lệ
    if (!$service->isValidStatusTransition($currentStatus, $status, $adminRole)) {
        $conn->rollback();
        jsonResponse([
            'status'  => 'error',
            'message' => "Không được phép chuyển trạng thái từ '{$currentStatus}' sang '{$status}'!"
        ], 422);
    }

    // Yêu cầu khi mở lại từ 'Đã xử lý' -> phải có nội dung lý do
    if ($currentStatus === 'Đã xử lý' && $status !== 'Đã xử lý' && $replyContent === '') {
        $conn->rollback();
        jsonResponse([
            'status'  => 'error',
            'message' => 'Vui lòng nhập lý do/phản hồi khi mở lại yêu cầu đã xử lý!'
        ], 422);
    }

    // Cập nhật trạng thái & nhân viên xử lý
    $updateStmt = $conn->prepare(
        "UPDATE contact_requests SET status = ?, processed_by = ?, responded_at = NOW() WHERE request_id = ?"
    );
    $updateStmt->bind_param("sii", $status, $adminId, $requestId);
    $updateStmt->execute();
    $updateStmt->close();

    // Ghi lịch sử thay đổi trạng thái nếu có đổi trạng thái
    if ($currentStatus !== $status) {
        $histStmt = $conn->prepare(
            "INSERT INTO request_status_history (request_id, old_status, new_status, changed_by) VALUES (?, ?, ?, ?)"
        );
        $histStmt->bind_param("issi", $requestId, $currentStatus, $status, $adminId);
        $histStmt->execute();
        $histStmt->close();
    }

    // Nếu có nội dung phản hồi mới -> thêm bản ghi mới vào request_replies (không ghi đè)
    if ($replyContent !== '') {
        $replyStmt = $conn->prepare(
            "INSERT INTO request_replies (request_id, admin_id, reply_content, created_at) VALUES (?, ?, ?, NOW())"
        );
        $replyStmt->bind_param("iis", $requestId, $adminId, $replyContent);
        $replyStmt->execute();
        $replyStmt->close();
    }

    $conn->commit();

    jsonResponse([
        'status'     => 'success',
        'message'    => 'Cập nhật trạng thái thành công!',
        'new_status' => $status
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('[AutoCare update_request] ' . $e->getMessage());
    jsonResponse(['status' => 'error', 'message' => 'Lỗi hệ thống khi cập nhật yêu cầu!'], 500);
}
?>
