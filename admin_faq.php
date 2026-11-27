<?php
require_once 'session_config.php';
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connect.php';

// Chỉ Quản trị viên (role=admin) mới được quản lý FAQ
if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['status' => 'unauthorized', 'message' => 'Vui lòng đăng nhập!']);
    exit;
}

if (($_SESSION['admin_role'] ?? 'staff') !== 'admin') {
    echo json_encode(['status' => 'forbidden', 'message' => 'Chỉ Quản trị viên mới có quyền quản lý FAQ!']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
}

// 1. Lấy danh sách tất cả FAQ
if ($action === 'list') {
    $result = $conn->query("SELECT faq_id, question, answer, keywords, is_active, created_at FROM chat_faq ORDER BY faq_id ASC");
    $data   = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. Thêm FAQ mới
if ($action === 'add') {
    $question = trim($_POST['question'] ?? '');
    $answer   = trim($_POST['answer'] ?? '');
    $keywords = trim($_POST['keywords'] ?? '');

    if (empty($question) || empty($answer)) {
        echo json_encode(['status' => 'error', 'message' => 'Câu hỏi và câu trả lời không được để trống!']);
        exit;
    }

    $stmt = $conn->prepare(
        "INSERT INTO chat_faq (question, answer, keywords, is_active) VALUES (?, ?, ?, 1)"
    );
    $stmt->bind_param("sss", $question, $answer, $keywords);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Thêm FAQ thành công!', 'faq_id' => $stmt->insert_id]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Lỗi khi thêm FAQ!']);
    }
    $stmt->close();
    exit;
}

// 3. Sửa FAQ
if ($action === 'edit') {
    $faqId    = intval($_POST['faq_id'] ?? 0);
    $question = trim($_POST['question'] ?? '');
    $answer   = trim($_POST['answer'] ?? '');
    $keywords = trim($_POST['keywords'] ?? '');

    if ($faqId <= 0 || empty($question) || empty($answer)) {
        echo json_encode(['status' => 'error', 'message' => 'Dữ liệu không hợp lệ!']);
        exit;
    }

    $stmt = $conn->prepare(
        "UPDATE chat_faq SET question = ?, answer = ?, keywords = ? WHERE faq_id = ?"
    );
    $stmt->bind_param("sssi", $question, $answer, $keywords, $faqId);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Cập nhật FAQ thành công!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Lỗi khi cập nhật!']);
    }
    $stmt->close();
    exit;
}

// 4. Bật/Tắt FAQ (toggle is_active)
if ($action === 'toggle') {
    $faqId = intval($_POST['faq_id'] ?? 0);

    if ($faqId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Mã FAQ không hợp lệ!']);
        exit;
    }

    // Lấy trạng thái hiện tại rồi đảo ngược
    $check = $conn->prepare("SELECT is_active FROM chat_faq WHERE faq_id = ?");
    $check->bind_param("i", $faqId);
    $check->execute();
    $row = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$row) {
        echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy FAQ!']);
        exit;
    }

    $newStatus = $row['is_active'] == 1 ? 0 : 1;
    $upd       = $conn->prepare("UPDATE chat_faq SET is_active = ? WHERE faq_id = ?");
    $upd->bind_param("ii", $newStatus, $faqId);

    if ($upd->execute()) {
        $label = $newStatus == 1 ? 'Bật' : 'Tắt';
        echo json_encode(['status' => 'success', 'message' => "Đã $label FAQ!", 'new_status' => $newStatus]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Lỗi khi cập nhật trạng thái!']);
    }
    $upd->close();
    exit;
}

// 5. Xóa FAQ
if ($action === 'delete') {
    $faqId = intval($_POST['faq_id'] ?? 0);

    if ($faqId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Mã FAQ không hợp lệ!']);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM chat_faq WHERE faq_id = ?");
    $stmt->bind_param("i", $faqId);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Đã xóa FAQ!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Lỗi khi xóa FAQ!']);
    }
    $stmt->close();
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Hành động không hợp lệ!']);
?>
