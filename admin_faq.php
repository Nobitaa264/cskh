<?php
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'CskhService.php';

// Chỉ Quản trị viên (role=admin) mới được quản lý FAQ
if (!isset($_SESSION['admin_id'])) {
    jsonResponse(['status' => 'unauthorized', 'message' => 'Vui lòng đăng nhập!'], 401);
}

if (($_SESSION['admin_role'] ?? 'staff') !== 'admin') {
    jsonResponse(['status' => 'forbidden', 'message' => 'Chỉ Quản trị viên mới có quyền quản lý FAQ!'], 403);
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
}

/**
 * Kiểm tra từ khóa có bị trùng với các FAQ khác hay không.
 */
function findDuplicateKeywords(mysqli $conn, string $keywordsStr, int $excludeFaqId = 0): array
{
    $incoming = array_filter(
        array_map(static fn($k) => mb_strtolower(trim($k), 'UTF-8'), explode(',', $keywordsStr)),
        static fn($k) => $k !== ''
    );
    if (empty($incoming)) {
        return [];
    }

    $stmt = $conn->prepare("SELECT faq_id, keywords FROM chat_faq WHERE faq_id != ?");
    $stmt->bind_param("i", $excludeFaqId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $existingMap = [];
    foreach ($rows as $row) {
        foreach (explode(',', $row['keywords'] ?? '') as $kw) {
            $kw = mb_strtolower(trim($kw), 'UTF-8');
            if ($kw !== '') {
                $existingMap[$kw] = true;
            }
        }
    }

    $dups = [];
    foreach ($incoming as $kw) {
        if (isset($existingMap[$kw])) {
            $dups[] = $kw;
        }
    }
    return array_values(array_unique($dups));
}

// 1. Lấy danh sách tất cả FAQ
if ($action === 'list') {
    $result = $conn->query("SELECT faq_id, question, answer, keywords, is_active, created_at FROM chat_faq ORDER BY faq_id ASC");
    $data   = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    jsonResponse(['status' => 'success', 'data' => $data]);
}

// Các thao tác thay đổi dữ liệu bắt buộc dùng POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
}

$service = new CskhService();

// 2. Thêm FAQ mới
if ($action === 'add') {
    $question = trim($_POST['question'] ?? '');
    $answer   = trim($_POST['answer'] ?? '');
    $keywords = trim($_POST['keywords'] ?? '');

    $validation = $service->validateFaqInput($question, $answer, $keywords);
    if (!$validation['valid']) {
        jsonResponse(['status' => 'error', 'message' => $validation['message']], 422);
    }

    $dups = findDuplicateKeywords($conn, $keywords, 0);
    if (!empty($dups)) {
        jsonResponse([
            'status'  => 'error',
            'message' => 'Từ khóa đã tồn tại ở FAQ khác: ' . implode(', ', $dups)
        ], 409);
    }

    $stmt = $conn->prepare(
        "INSERT INTO chat_faq (question, answer, keywords, is_active) VALUES (?, ?, ?, 1)"
    );
    $stmt->bind_param("sss", $question, $answer, $keywords);
    $stmt->execute();
    $newId = $stmt->insert_id;
    $stmt->close();

    jsonResponse(['status' => 'success', 'message' => 'Thêm FAQ thành công!', 'faq_id' => $newId]);
}

// 3. Sửa FAQ
if ($action === 'edit') {
    $faqId    = intval($_POST['faq_id'] ?? 0);
    $question = trim($_POST['question'] ?? '');
    $answer   = trim($_POST['answer'] ?? '');
    $keywords = trim($_POST['keywords'] ?? '');

    if ($faqId <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'Mã FAQ không hợp lệ!'], 400);
    }

    $validation = $service->validateFaqInput($question, $answer, $keywords);
    if (!$validation['valid']) {
        jsonResponse(['status' => 'error', 'message' => $validation['message']], 422);
    }

    $dups = findDuplicateKeywords($conn, $keywords, $faqId);
    if (!empty($dups)) {
        jsonResponse([
            'status'  => 'error',
            'message' => 'Từ khóa bị trùng với FAQ khác: ' . implode(', ', $dups)
        ], 409);
    }

    $stmt = $conn->prepare(
        "UPDATE chat_faq SET question = ?, answer = ?, keywords = ? WHERE faq_id = ?"
    );
    $stmt->bind_param("sssi", $question, $answer, $keywords, $faqId);
    $stmt->execute();
    $stmt->close();

    jsonResponse(['status' => 'success', 'message' => 'Cập nhật FAQ thành công!']);
}

// 4. Bật/Tắt FAQ
if ($action === 'toggle') {
    $faqId = intval($_POST['faq_id'] ?? 0);
    if ($faqId <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'Mã FAQ không hợp lệ!'], 400);
    }

    $check = $conn->prepare("SELECT is_active FROM chat_faq WHERE faq_id = ?");
    $check->bind_param("i", $faqId);
    $check->execute();
    $row = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$row) {
        jsonResponse(['status' => 'error', 'message' => 'Không tìm thấy FAQ!'], 404);
    }

    $newStatus = $row['is_active'] == 1 ? 0 : 1;
    $upd       = $conn->prepare("UPDATE chat_faq SET is_active = ? WHERE faq_id = ?");
    $upd->bind_param("ii", $newStatus, $faqId);
    $upd->execute();
    $upd->close();

    $label = $newStatus == 1 ? 'Bật' : 'Tắt';
    jsonResponse(['status' => 'success', 'message' => "Đã $label FAQ!", 'new_status' => $newStatus]);
}

// 5. Xóa FAQ
if ($action === 'delete') {
    $faqId = intval($_POST['faq_id'] ?? 0);
    if ($faqId <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'Mã FAQ không hợp lệ!'], 400);
    }

    $stmt = $conn->prepare("DELETE FROM chat_faq WHERE faq_id = ?");
    $stmt->bind_param("i", $faqId);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 0) {
        jsonResponse(['status' => 'error', 'message' => 'Không tìm thấy FAQ!'], 404);
    }

    jsonResponse(['status' => 'success', 'message' => 'Đã xóa FAQ!']);
}

jsonResponse(['status' => 'error', 'message' => 'Hành động không hợp lệ!'], 400);
?>
