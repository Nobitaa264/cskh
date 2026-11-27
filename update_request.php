<?php
require_once 'session_config.php';
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connect.php';

// 1. Kiểm tra phiên đăng nhập của Admin & CSRF Token
if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['status' => 'unauthorized', 'message' => 'Phiên đăng nhập đã hết hạn!']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ!']);
    exit;
}

requireCsrfToken();

require_once 'CskhService.php';
$requestCode  = trim($_POST['request_code'] ?? '');
$status       = trim($_POST['status'] ?? '');
$replyContent = trim($_POST['reply'] ?? '');
$adminId      = (int)$_SESSION['admin_id'];

$service = new CskhService();
if (empty($requestCode) || !$service->isValidRequestStatus($status)) {
    echo json_encode(['status' => 'error', 'message' => 'Dữ liệu cập nhật hoặc trạng thái không hợp lệ!']);
    exit;
}

// 2. Kiểm tra tồn tại của yêu cầu theo mã request_code
$stmt = $conn->prepare("SELECT request_id FROM contact_requests WHERE request_code = ?");
$stmt->bind_param("s", $requestCode);
$stmt->execute();
$res = $stmt->get_result();

if ($req = $res->fetch_assoc()) {
    $requestId = $req['request_id'];

    // 3. Cập nhật TRẠNG THÁI MỚI và NHÂN VIÊN XỬ LÝ trong bảng contact_requests
    $updateStmt = $conn->prepare("UPDATE contact_requests SET status = ?, processed_by = ?, responded_at = NOW() WHERE request_id = ?");
    $updateStmt->bind_param("sii", $status, $adminId, $requestId);
    
    if (!$updateStmt->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Lỗi khi cập nhật trạng thái cơ sở dữ liệu!']);
        exit;
    }

    // 4. Nếu có nhập nội dung phản hồi mới thì chèn vào bảng request_replies
    if (!empty($replyContent)) {
        $replyStmt = $conn->prepare("INSERT INTO request_replies (request_id, admin_id, reply_content, created_at) VALUES (?, ?, ?, NOW())");
        $replyStmt->bind_param("iis", $requestId, $adminId, $replyContent);
        $replyStmt->execute();
    }

    echo json_encode([
        'status' => 'success', 
        'message' => 'Cập nhật trạng thái thành thành công!',
        'new_status' => $status
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy yêu cầu này trong hệ thống!']);
}
?>