<?php
require_once 'session_config.php';
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}
$adminRole = $_SESSION['admin_role'] ?? 'staff';
$adminName = $_SESSION['admin_name'] ?? 'Nhân viên';
$csrfToken = getCsrfToken();
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken) ?>"/>
  <title>AutoCare – Quản trị CSKH</title>
  <link rel="stylesheet" href="style.css"/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
  <style>
    /* ===== REPLY HISTORY TIMELINE ===== */
    .reply-timeline { margin-top: 16px; }
    .reply-item {
      background: rgba(255,255,255,0.06);
      border-left: 3px solid #6d28d9;
      border-radius: 0 8px 8px 0;
      padding: 12px 16px;
      margin-bottom: 10px;
    }
    .reply-item .reply-meta {
      font-size: 0.78rem;
      color: #94a3b8;
      margin-bottom: 6px;
    }
    .reply-item .reply-meta strong { color: #a29bfe; }
    .reply-item .reply-body { color: #e2e8f0; font-size: 0.92rem; white-space: pre-wrap; }

    /* ===== CHAT PANEL ===== */
    .chat-panel-overlay {
      display: none; position: fixed; inset: 0;
      background: rgba(0,0,0,0.6); z-index: 1000;
      align-items: center; justify-content: center;
    }
    .chat-panel-overlay.active { display: flex; }
    .chat-panel {
      background: #1e293b; border-radius: 16px;
      width: 600px; max-width: 95vw; max-height: 85vh;
      display: flex; flex-direction: column; overflow: hidden;
      box-shadow: 0 20px 60px rgba(0,0,0,0.5);
    }
    .chat-panel-header {
      padding: 16px 20px;
      background: linear-gradient(135deg,#6d28d9,#4f46e5);
      display: flex; align-items: center; justify-content: space-between;
    }
    .chat-panel-header h3 { color:#fff; margin:0; font-size:1rem; }
    .chat-panel-body { flex:1; overflow-y:auto; padding:16px; display:flex; flex-direction:column; gap:10px; }
    .chat-bubble { max-width: 80%; padding: 10px 14px; border-radius: 12px; font-size: 0.88rem; line-height: 1.5; }
    .bubble-customer { background:#334155; color:#e2e8f0; align-self:flex-start; border-bottom-left-radius:2px; }
    .bubble-chatbot  { background:#1e3a5f; color:#93c5fd; align-self:flex-start; border-bottom-left-radius:2px; }
    .bubble-employee { background:#4c1d95; color:#ddd6fe; align-self:flex-end; border-bottom-right-radius:2px; }
    .bubble-time { font-size:0.72rem; opacity:0.6; margin-top:4px; }
    .chat-panel-footer { padding:14px 16px; border-top:1px solid rgba(255,255,255,0.08); display:flex; gap:10px; }
    .chat-panel-footer textarea {
      flex:1; background:#0f172a; border:1px solid #334155; border-radius:8px;
      color:#e2e8f0; padding:10px 12px; resize:none; height:60px; font-size:0.88rem;
    }
    .chat-panel-footer textarea:focus { outline:none; border-color:#6d28d9; }
    .btn-chat-send {
      background: linear-gradient(135deg,#6d28d9,#4f46e5);
      color:#fff; border:none; border-radius:8px;
      padding:0 20px; cursor:pointer; font-weight:600;
    }
    .btn-close-chat { background:none; border:none; color:#fff; font-size:1.2rem; cursor:pointer; }
    .btn-end-chat {
      background:#ef4444; color:#fff; border:none; border-radius:6px;
      padding:6px 14px; font-size:0.82rem; cursor:pointer; font-weight:600;
    }

    /* ===== FAQ MANAGEMENT ===== */
    .faq-row-active  { border-left: 3px solid #22c55e !important; }
    .faq-row-inactive{ border-left: 3px solid #ef4444 !important; opacity: 0.65; }
    .modal-overlay {
      display: none; position:fixed; inset:0;
      background:rgba(0,0,0,0.65); z-index:2000;
      align-items:center; justify-content:center;
    }
    .modal-overlay.active { display:flex; }
    .modal-box {
      background:#1e293b; border-radius:14px; padding:28px;
      width:520px; max-width:95vw;
      box-shadow:0 20px 60px rgba(0,0,0,0.5);
    }
    .modal-box h3 { color:#fff; margin:0 0 18px; }
    .modal-box textarea, .modal-box input {
      width:100%; background:#0f172a; border:1px solid #334155;
      border-radius:8px; color:#e2e8f0; padding:10px 12px; font-size:0.88rem;
      margin-bottom:12px; box-sizing:border-box;
    }
    .modal-box textarea { resize:vertical; min-height:80px; }
    .modal-box textarea:focus, .modal-box input:focus { outline:none; border-color:#6d28d9; }
    .modal-actions { display:flex; gap:10px; justify-content:flex-end; margin-top:6px; }
    .btn-modal-cancel { background:#334155; color:#e2e8f0; border:none; border-radius:8px; padding:9px 20px; cursor:pointer; }
    .btn-modal-save   { background:linear-gradient(135deg,#6d28d9,#4f46e5); color:#fff; border:none; border-radius:8px; padding:9px 20px; cursor:pointer; font-weight:600; }

    /* Tab nav */
    .tab-nav { display:flex; gap:4px; margin-bottom:20px; }
    .tab-btn {
      padding:9px 20px; border:none; border-radius:8px; cursor:pointer;
      font-weight:600; font-size:0.88rem; background:rgba(255,255,255,0.07); color:#94a3b8;
      transition:all .2s;
    }
    .tab-btn.active { background:linear-gradient(135deg,#6d28d9,#4f46e5); color:#fff; }
    .tab-pane { display:none; }
    .tab-pane.active { display:block; }
  </style>
</head>
<body style="background:#0f172a; padding:20px;">
<div class="admin-container" style="max-width:1200px;margin:0 auto;">

  <!-- HEADER -->
  <div class="dashboard-header-bar">
    <h2><i class="fas fa-tasks"></i> AutoCare – Quản lý CSKH
      <small style="font-size:0.75rem;color:#94a3b8;margin-left:10px;">
        <?= htmlspecialchars($adminName) ?>
        <span style="background:<?= $adminRole==='admin'?'#6d28d9':'#334155' ?>;color:#fff;padding:2px 8px;border-radius:4px;margin-left:6px;">
          <?= $adminRole==='admin'?'Admin':'Nhân viên' ?>
        </span>
      </small>
    </h2>
    <button onclick="logoutAdmin()" class="btn-logout-danger"><i class="fas fa-sign-out-alt"></i> Đăng xuất</button>
  </div>

  <!-- TAB NAV -->
  <div class="tab-nav">
    <button class="tab-btn active" onclick="switchTab('tab-requests',this)"><i class="fas fa-clipboard-list"></i> Yêu cầu</button>
    <button class="tab-btn" onclick="switchTab('tab-chats',this)"><i class="fas fa-comments"></i> Chat trực tiếp</button>
    <?php if ($adminRole === 'admin'): ?>
    <button class="tab-btn" onclick="switchTab('tab-faq',this); loadFaq();"><i class="fas fa-question-circle"></i> Quản lý FAQ</button>
    <?php endif; ?>
  </div>

  <!-- TAB 1: YÊU CẦU -->
  <div id="tab-requests" class="tab-pane active">
    <!-- VIEW: DANH SÁCH -->
    <div id="dashboardView">
      <div class="filter-bar-custom">
        <div class="search-input-box">
          <i class="fas fa-search"></i>
          <input type="text" id="searchKeyword" placeholder="Tìm theo Tên, SĐT hoặc Mã yêu cầu..."/>
        </div>
        <select id="filterStatus" class="select-status-box">
          <option value="">-- Tất cả trạng thái --</option>
          <option value="Chưa xử lý">🔴 Chưa xử lý</option>
          <option value="Đang xử lý">🟡 Đang xử lý</option>
          <option value="Đã xử lý">🟢 Đã xử lý</option>
        </select>
        <button onclick="loadRequests()" class="btn-filter-action"><i class="fas fa-filter"></i> Lọc</button>
      </div>

      <div class="card-table-wrapper">
        <table class="admin-table-wide" id="reqTable">
          <thead>
            <tr>
              <th style="width:130px">Mã YC</th>
              <th style="width:160px">Khách hàng</th>
              <th style="width:120px">SĐT</th>
              <th style="width:160px">Xe quan tâm</th>
              <th>Nội dung</th>
              <th style="width:120px">Trạng thái</th>
              <th style="width:110px;text-align:center">Thao tác</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>

    <!-- VIEW: CHI TIẾT YÊU CẦU -->
    <div id="detailView" style="display:none">
      <div class="dashboard-header-bar">
        <h2 id="detailTitle"><i class="fas fa-info-circle"></i> Chi tiết yêu cầu</h2>
        <button onclick="closeDetail()" class="btn-filter-action"><i class="fas fa-arrow-left"></i> Quay lại</button>
      </div>

      <div style="display:grid;grid-template-columns:1.5fr 1fr;gap:20px;">

        <!-- CỘT TRÁI: Thông tin + Lịch sử phản hồi -->
        <div>
          <div class="card" style="margin-bottom:16px">
            <h3 style="margin-bottom:15px;color:#fff">Thông tin khách hàng</h3>
            <p><strong>Họ và tên:</strong> <span id="d-name"></span></p>
            <p><strong>Số điện thoại:</strong> <span id="d-phone"></span></p>
            <p><strong>Email:</strong> <span id="d-email"></span></p>
            <p><strong>Xe quan tâm:</strong> <span id="d-vehicle"></span></p>
            <p><strong>Thời gian gửi:</strong> <span id="d-time"></span></p>
            <div style="margin-top:12px;padding:14px;background:rgba(255,255,255,0.05);border-radius:8px">
              <strong>Nội dung:</strong><br>
              <span id="d-content" style="display:block;margin-top:6px;color:#cbd5e1;white-space:pre-wrap"></span>
            </div>
          </div>

          <!-- LỊCH SỬ PHẢN HỒI -->
          <div class="card" style="margin-bottom:16px">
            <h3 style="color:#a29bfe;margin-bottom:4px"><i class="fas fa-history"></i> Lịch sử phản hồi</h3>
            <p style="font-size:0.8rem;color:#64748b;margin-bottom:12px">Toàn bộ phản hồi theo thứ tự thời gian</p>
            <div id="repliesTimeline" class="reply-timeline">
              <p style="color:#64748b;font-style:italic">Chưa có phản hồi nào.</p>
            </div>
          </div>

          <!-- LỊCH SỬ THAY ĐỔI TRẠNG THÁI -->
          <div class="card">
            <h3 style="color:#a29bfe;margin-bottom:4px"><i class="fas fa-exchange-alt"></i> Lịch sử trạng thái</h3>
            <div id="statusHistoryBox" style="margin-top:10px;font-size:0.84rem;color:#cbd5e1">
              <p style="color:#64748b;font-style:italic">Chưa có lịch sử.</p>
            </div>
          </div>
        </div>

        <!-- CỘT PHẢI: Gửi phản hồi mới -->
        <div class="card">
          <h3 style="margin-bottom:15px;color:#fff">Xử lý &amp; Gửi phản hồi mới</h3>
          <form id="frmAdminReply">
            <div class="form-group">
              <label>Trạng thái:</label>
              <select id="reqStatus" class="form-control">
                <option value="Chưa xử lý">Chưa xử lý</option>
                <option value="Đang xử lý">Đang xử lý</option>
                <option value="Đã xử lý">Đã xử lý</option>
              </select>
            </div>
            <div class="form-group">
              <label>Nội dung phản hồi mới:</label>
              <textarea id="adminReply" class="form-control" style="min-height:140px"
                        placeholder="Nhập nội dung phản hồi... (có thể để trống nếu chỉ cập nhật trạng thái)"></textarea>
            </div>
            <button type="submit" class="btn-submit"><i class="fas fa-paper-plane"></i> Gửi phản hồi</button>
          </form>
        </div>
      </div>
    </div>
  </div><!-- end tab-requests -->

  <!-- TAB 2: CHAT TRỰC TIẾP -->
  <div id="tab-chats" class="tab-pane">
    <div class="card-table-wrapper">
      <h3 style="color:#a29bfe;margin-bottom:15px"><i class="fas fa-comments"></i> Phiên Chat đang chờ / đang xử lý</h3>
      <table class="admin-table-wide" id="chatTable">
        <thead>
          <tr>
            <th style="width:180px">Mã phiên Chat</th>
            <th style="width:130px">Khách hàng</th>
            <th style="width:130px">Phụ trách</th>
            <th style="width:130px">Thời gian tạo</th>
            <th>Tin nhắn gần nhất</th>
            <th style="width:120px">Trạng thái</th>
            <th style="width:150px;text-align:center">Thao tác</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div><!-- end tab-chats -->

  <?php if ($adminRole === 'admin'): ?>
  <!-- TAB 3: QUẢN LÝ FAQ -->
  <div id="tab-faq" class="tab-pane">
    <div class="card-table-wrapper">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px">
        <h3 style="color:#a29bfe;margin:0"><i class="fas fa-question-circle"></i> Danh sách FAQ Chatbot</h3>
        <button onclick="openFaqModal()" class="btn-submit" style="padding:9px 18px;font-size:0.88rem">
          <i class="fas fa-plus"></i> Thêm FAQ mới
        </button>
      </div>
      <table class="admin-table-wide" id="faqTable">
        <thead>
          <tr>
            <th style="width:50px">#</th>
            <th>Câu hỏi</th>
            <th>Từ khóa</th>
            <th style="width:90px;text-align:center">Trạng thái</th>
            <th style="width:160px;text-align:center">Thao tác</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

</div><!-- end admin-container -->

<!-- ===== CHAT PANEL (Nhân viên trả lời chat) ===== -->
<div id="chatPanelOverlay" class="chat-panel-overlay">
  <div class="chat-panel">
    <div class="chat-panel-header">
      <h3><i class="fas fa-headset"></i> <span id="chatPanelTitle">Hỗ trợ khách hàng</span></h3>
      <div style="display:flex;gap:8px;align-items:center">
        <button id="btnEndChat" class="btn-end-chat" onclick="endChat()"><i class="fas fa-times-circle"></i> Kết thúc</button>
        <button class="btn-close-chat" onclick="closeChatPanel()"><i class="fas fa-times"></i></button>
      </div>
    </div>
    <div class="chat-panel-body" id="chatPanelMessages"></div>
    <div class="chat-panel-footer">
      <textarea id="chatReplyInput" placeholder="Nhập nội dung tư vấn..."></textarea>
      <button class="btn-chat-send" onclick="sendChatReply()"><i class="fas fa-paper-plane"></i></button>
    </div>
  </div>
</div>

<!-- ===== MODAL FAQ ===== -->
<div id="faqModal" class="modal-overlay">
  <div class="modal-box">
    <h3 id="faqModalTitle">Thêm câu hỏi FAQ</h3>
    <input type="hidden" id="faqEditId" value="0">
    <label style="color:#94a3b8;font-size:0.82rem">Câu hỏi:</label>
    <input type="text" id="faqQuestion" placeholder="Nhập câu hỏi...">
    <label style="color:#94a3b8;font-size:0.82rem">Câu trả lời:</label>
    <textarea id="faqAnswer" style="min-height:100px" placeholder="Nhập câu trả lời đầy đủ..."></textarea>
    <label style="color:#94a3b8;font-size:0.82rem">Từ khóa (phân cách bằng dấu phẩy):</label>
    <input type="text" id="faqKeywords" placeholder="VD: báo giá, giá xe, lăn bánh">
    <div class="modal-actions">
      <button class="btn-modal-cancel" onclick="closeFaqModal()">Hủy</button>
      <button class="btn-modal-save" onclick="saveFaq()">Lưu FAQ</button>
    </div>
  </div>
</div>

<script>
// =============================================
// UTILS
// =============================================
function getAdminCsrf() {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta ? meta.getAttribute('content') : '';
}

function escHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g,'&amp;').replace(/</g,'&lt;')
    .replace(/>/g,'&gt;').replace(/"/g,'&quot;')
    .replace(/'/g,'&#39;');
}

function switchTab(id, btn) {
  document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById(id).classList.add('active');
  btn.classList.add('active');
  if (id === 'tab-chats') loadChatWaitingList();
}

// =============================================
// ĐĂNG XUẤT
// =============================================
function logoutAdmin() {
  fetch('logout.php', {
    method:'POST',
    headers:{ 'X-CSRF-Token': getAdminCsrf() },
    credentials:'same-origin'
  }).then(() => { window.location.href = 'index.html'; });
}

// =============================================
// TAB 1: DANH SÁCH YÊU CẦU
// =============================================
function loadRequests() {
  const search = document.getElementById('searchKeyword').value;
  const status = document.getElementById('filterStatus').value;
  const url = `get_requests.php?search=${encodeURIComponent(search)}&status=${encodeURIComponent(status)}&t=${Date.now()}`;

  fetch(url, { cache:'no-store', credentials:'same-origin' })
    .then(r => r.json())
    .then(res => {
      if (res.status === 'unauthorized') { window.location.href = 'admin_login.php'; return; }
      const tbody = document.querySelector('#reqTable tbody');
      tbody.innerHTML = '';
      if (!res.data || res.data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#64748b">Không tìm thấy kết quả nào</td></tr>';
        return;
      }
      res.data.forEach(req => {
        const badge = req.status === 'Chưa xử lý' ? 'badge-pending'
                    : req.status === 'Đang xử lý'  ? 'badge-processing' : 'badge-resolved';
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td><strong>${escHtml(req.request_code)}</strong></td>
          <td>${escHtml(req.customer_name)}</td>
          <td>${escHtml(req.phone)}</td>
          <td>${escHtml(req.vehicle_interest || '—')}</td>
          <td class="text-truncate">${escHtml(req.content)}</td>
          <td><span class="badge ${badge}">${escHtml(req.status)}</span></td>
          <td style="text-align:center">
            <button class="btn-sm btn-primary" onclick="viewDetail('${escHtml(req.request_code)}')">
              <i class="fas fa-eye"></i> Xem
            </button>
          </td>`;
        tbody.appendChild(tr);
      });
    });
}

// =============================================
// CHI TIẾT YÊU CẦU + LỊCH SỬ PHẢN HỒI
// =============================================
let currentRequestCode = '';

function viewDetail(code) {
  currentRequestCode = code;
  fetch(`get_request_detail.php?code=${encodeURIComponent(code)}`, { credentials:'same-origin' })
    .then(r => r.json())
    .then(res => {
      if (res.status !== 'success') { alert(res.message); return; }
      const req = res.data;

      document.getElementById('dashboardView').style.display = 'none';
      document.getElementById('detailView').style.display = 'block';
      document.getElementById('detailTitle').innerHTML =
        `<i class="fas fa-info-circle"></i> Chi tiết yêu cầu: <strong>${escHtml(req.request_code)}</strong>`;

      document.getElementById('d-name').textContent    = req.customer_name;
      document.getElementById('d-phone').textContent   = req.phone;
      document.getElementById('d-email').textContent   = req.email || '—';
      document.getElementById('d-vehicle').textContent = req.vehicle_interest || '—';
      document.getElementById('d-time').textContent    = req.created_at;
      document.getElementById('d-content').textContent = req.content;

      // Trạng thái hiện tại
      document.getElementById('reqStatus').value = req.status;

      // Render lịch sử phản hồi & lịch sử trạng thái
      renderRepliesTimeline(req.replies_list || []);
      renderStatusHistory(req.status_history || []);
    })
    .catch(() => alert('Lỗi kết nối khi tải chi tiết yêu cầu!'));
}

function renderStatusHistory(history) {
  const box = document.getElementById('statusHistoryBox');
  if (!box) return;
  if (!history || history.length === 0) {
    box.innerHTML = '<p style="color:#64748b;font-style:italic">Chưa có lịch sử.</p>';
    return;
  }
  box.innerHTML = history.map(h => `
    <div style="padding:6px 0;border-bottom:1px solid rgba(255,255,255,0.06)">
      <span style="color:#94a3b8">${escHtml(h.changed_at)}</span> ·
      <strong>${escHtml(h.changed_by_name)}</strong>:
      ${h.old_status ? `<span>${escHtml(h.old_status)}</span> → ` : ''}
      <strong style="color:#a29bfe">${escHtml(h.new_status)}</strong>
    </div>
  `).join('');
}

function renderRepliesTimeline(replies) {
  const container = document.getElementById('repliesTimeline');
  if (!replies || replies.length === 0) {
    container.innerHTML = '<p style="color:#64748b;font-style:italic">Chưa có phản hồi nào.</p>';
    return;
  }
  container.innerHTML = replies.map((r, i) => `
    <div class="reply-item">
      <div class="reply-meta">
        <strong><i class="fas fa-user-tie"></i> ${escHtml(r.admin_name)}</strong>
        &nbsp;·&nbsp; ${escHtml(r.created_at)}
        &nbsp;·&nbsp; <span style="color:#64748b">Phản hồi #${i+1}</span>
      </div>
      <div class="reply-body">${escHtml(r.reply_content)}</div>
    </div>
  `).join('');
}

function closeDetail() {
  document.getElementById('detailView').style.display = 'none';
  document.getElementById('dashboardView').style.display = 'block';
  document.getElementById('adminReply').value = '';
  loadRequests();
}

document.getElementById('frmAdminReply').addEventListener('submit', function(e) {
  e.preventDefault();
  const status  = document.getElementById('reqStatus').value;
  const reply   = document.getElementById('adminReply').value.trim();

  const fd = new FormData();
  fd.append('request_code', currentRequestCode);
  fd.append('status', status);
  fd.append('reply', reply);

  fetch('update_request.php', {
    method:'POST',
    headers:{ 'X-CSRF-Token': getAdminCsrf() },
    body:fd,
    credentials:'same-origin'
  })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'success') {
        document.getElementById('adminReply').value = '';
        // Reload chi tiết để thấy phản hồi mới trong timeline
        viewDetail(currentRequestCode);
      } else {
        alert(data.message);
      }
    });
});

// =============================================
// TAB 2: CHAT TRỰC TIẾP
// =============================================
let currentConvId = null;
let chatRefreshTimer = null;
const chatCache = {};
const isMainAdmin = <?= json_encode($adminRole === 'admin') ?>;

function loadChatWaitingList() {
  fetch('admin_chat_api.php?action=get_waiting_chats', { credentials:'same-origin' })
    .then(r => r.json())
    .then(res => {
      const tbody = document.querySelector('#chatTable tbody');
      if (!tbody) return;
      tbody.innerHTML = '';
      if (!res.data || res.data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#64748b">Không có phiên chat nào</td></tr>';
        return;
      }
      res.data.forEach(c => {
        chatCache[c.conversation_id] = c;
        const badge = c.status === 'waiting'
          ? '<span class="badge badge-pending">🔴 Đang chờ</span>'
          : c.status === 'assigned'
            ? '<span class="badge badge-processing">🟡 Đã tiếp nhận</span>'
            : '<span class="badge badge-resolved">⚫ Đã đóng</span>';

        let actionHtml = `<button class="btn-sm btn-primary" onclick="openChatPanelById(${Number(c.conversation_id)})"><i class="fas fa-reply"></i> Xem / Trả lời</button>`;
        if (c.status === 'closed' && isMainAdmin) {
          actionHtml = `<button class="btn-sm" style="background:#334155;color:#fff" onclick="reopenChat(${Number(c.conversation_id)})"><i class="fas fa-redo"></i> Mở lại</button>`;
        }

        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td><strong style="font-size:0.78rem">${escHtml(c.session_code)}</strong></td>
          <td>${escHtml(c.customer_name || '—')}</td>
          <td style="font-size:0.84rem;color:#cbd5e1">${escHtml(c.assigned_admin_name || 'Chưa nhận')}</td>
          <td>${escHtml(c.created_at)}</td>
          <td style="font-size:0.85rem">${escHtml(c.last_msg || '—')}</td>
          <td>${badge}</td>
          <td style="text-align:center">${actionHtml}</td>`;
        tbody.appendChild(tr);
      });
    })
    .catch(() => {});
}

function openChatPanelById(convId) {
  const c = chatCache[convId];
  openChatPanel(convId, c ? c.session_code : String(convId));
}

function reopenChat(convId) {
  const fd = new FormData();
  fd.append('action', 'reopen_chat');
  fd.append('conversation_id', convId);

  fetch('admin_chat_api.php', {
    method:'POST',
    headers:{ 'X-CSRF-Token': getAdminCsrf() },
    body:fd,
    credentials:'same-origin'
  })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'success') loadChatWaitingList();
      else alert(data.message || 'Không thể mở lại phiên chat!');
    })
    .catch(() => alert('Lỗi kết nối máy chủ!'));
}

function openChatPanel(convId, sessionCode) {
  currentConvId = convId;
  document.getElementById('chatPanelTitle').textContent = 'Phiên: ' + sessionCode;
  document.getElementById('chatPanelOverlay').classList.add('active');
  loadChatDetail(convId);

  // Auto-refresh tin nhắn mỗi 3s khi panel mở
  if (chatRefreshTimer) clearInterval(chatRefreshTimer);
  chatRefreshTimer = setInterval(() => loadChatDetail(convId), 3000);
}

function closeChatPanel() {
  document.getElementById('chatPanelOverlay').classList.remove('active');
  if (chatRefreshTimer) { clearInterval(chatRefreshTimer); chatRefreshTimer = null; }
  currentConvId = null;
  loadChatWaitingList();
}

function loadChatDetail(convId) {
  fetch(`admin_chat_api.php?action=get_chat_detail&conversation_id=${convId}`, { credentials:'same-origin' })
    .then(r => r.json())
    .then(res => {
      if (res.status !== 'success') return;
      const container = document.getElementById('chatPanelMessages');
      const wasAtBottom = container.scrollHeight - container.clientHeight <= container.scrollTop + 60;

      container.innerHTML = res.messages.map(m => {
        const cls = m.sender_type === 'customer' ? 'bubble-customer'
                  : m.sender_type === 'chatbot'  ? 'bubble-chatbot' : 'bubble-employee';
        const label = m.sender_type === 'customer' ? '👤 Khách'
                    : m.sender_type === 'chatbot'  ? '🤖 Bot'
                    : `👷 ${escHtml(m.admin_name || 'Nhân viên')}`;
        return `<div class="chat-bubble ${cls}">
          <div style="font-size:0.72rem;opacity:0.7;margin-bottom:4px">${label}</div>
          ${escHtml(m.message_content)}
          <div class="bubble-time">${escHtml(m.sent_at)}</div>
        </div>`;
      }).join('');

      if (wasAtBottom) container.scrollTop = container.scrollHeight;
    });
}

function sendChatReply() {
  const msg = document.getElementById('chatReplyInput').value.trim();
  if (!msg || !currentConvId) return;

  const fd = new FormData();
  fd.append('action', 'reply_chat');
  fd.append('conversation_id', currentConvId);
  fd.append('message', msg);

  fetch('admin_chat_api.php', {
    method:'POST',
    headers:{ 'X-CSRF-Token': getAdminCsrf() },
    body:fd,
    credentials:'same-origin'
  })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'success') {
        document.getElementById('chatReplyInput').value = '';
        loadChatDetail(currentConvId);
      } else {
        alert(data.message || 'Lỗi khi gửi!');
      }
    });
}

// Enter để gửi (Shift+Enter xuống dòng)
document.getElementById('chatReplyInput').addEventListener('keydown', function(e) {
  if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendChatReply(); }
});

function endChat() {
  if (!currentConvId) return;
  if (!confirm('Kết thúc phiên hỗ trợ này?')) return;

  const fd = new FormData();
  fd.append('action', 'close_chat');
  fd.append('conversation_id', currentConvId);

  fetch('admin_chat_api.php', {
    method:'POST',
    headers:{ 'X-CSRF-Token': getAdminCsrf() },
    body:fd,
    credentials:'same-origin'
  })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'success') {
        closeChatPanel();
      } else {
        alert(data.message);
      }
    });
}

// =============================================
// TAB 3: QUẢN LÝ FAQ
// =============================================
const faqCache = {};

function loadFaq() {
  fetch('admin_faq.php?action=list', { credentials:'same-origin' })
    .then(r => r.json())
    .then(res => {
      const tbody = document.querySelector('#faqTable tbody');
      if (!tbody) return;
      tbody.innerHTML = '';
      if (!res.data || res.data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#64748b">Chưa có FAQ nào</td></tr>';
        return;
      }
      res.data.forEach(f => {
        const id = Number(f.faq_id);
        faqCache[id] = f;
        const rowClass = f.is_active == 1 ? 'faq-row-active' : 'faq-row-inactive';
        const toggleLabel = f.is_active == 1 ? '🟢 Đang bật' : '🔴 Đã tắt';
        const tr = document.createElement('tr');
        tr.className = rowClass;
        tr.innerHTML = `
          <td>${id}</td>
          <td style="font-size:0.88rem">${escHtml(f.question)}</td>
          <td style="font-size:0.78rem;color:#94a3b8">${escHtml(f.keywords)}</td>
          <td style="text-align:center">
            <button class="btn-sm" style="background:rgba(255,255,255,0.08);color:#e2e8f0"
                    onclick="toggleFaq(${id})">${toggleLabel}</button>
          </td>
          <td style="text-align:center;display:flex;gap:6px;justify-content:center">
            <button class="btn-sm btn-primary" onclick="openFaqModalById(${id})">
              <i class="fas fa-edit"></i>
            </button>
            <button class="btn-sm" style="background:#ef4444;color:#fff" onclick="deleteFaq(${id})">
              <i class="fas fa-trash"></i>
            </button>
          </td>`;
        tbody.appendChild(tr);
      });
    })
    .catch(() => alert('Lỗi tải danh sách FAQ!'));
}

function openFaqModalById(id) {
  const f = faqCache[id];
  if (!f) return;
  openFaqModal(Number(f.faq_id), f.question || '', f.answer || '', f.keywords || '');
}

function openFaqModal(id=0, q='', a='', kw='') {
  document.getElementById('faqEditId').value = id;
  document.getElementById('faqModalTitle').textContent = id > 0 ? 'Sửa câu hỏi FAQ' : 'Thêm câu hỏi FAQ';
  document.getElementById('faqQuestion').value = q;
  document.getElementById('faqAnswer').value   = a;
  document.getElementById('faqKeywords').value = kw;
  document.getElementById('faqModal').classList.add('active');
}

function closeFaqModal() {
  document.getElementById('faqModal').classList.remove('active');
}

function saveFaq() {
  const id  = parseInt(document.getElementById('faqEditId').value);
  const q   = document.getElementById('faqQuestion').value.trim();
  const a   = document.getElementById('faqAnswer').value.trim();
  const kw  = document.getElementById('faqKeywords').value.trim();

  if (!q || !a) { alert('Vui lòng nhập câu hỏi và câu trả lời!'); return; }

  const fd = new FormData();
  fd.append('action', id > 0 ? 'edit' : 'add');
  if (id > 0) fd.append('faq_id', id);
  fd.append('question', q);
  fd.append('answer', a);
  fd.append('keywords', kw);

  fetch('admin_faq.php', {
    method:'POST',
    headers:{ 'X-CSRF-Token': getAdminCsrf() },
    body:fd,
    credentials:'same-origin'
  })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'success') {
        closeFaqModal();
        loadFaq();
      } else {
        alert(data.message);
      }
    });
}

function toggleFaq(id) {
  const fd = new FormData();
  fd.append('action', 'toggle');
  fd.append('faq_id', id);

  fetch('admin_faq.php', {
    method:'POST',
    headers:{ 'X-CSRF-Token': getAdminCsrf() },
    body:fd,
    credentials:'same-origin'
  })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'success') loadFaq();
      else alert(data.message);
    });
}

function deleteFaq(id) {
  if (!confirm('Xóa FAQ này?')) return;
  const fd = new FormData();
  fd.append('action', 'delete');
  fd.append('faq_id', id);

  fetch('admin_faq.php', {
    method:'POST',
    headers:{ 'X-CSRF-Token': getAdminCsrf() },
    body:fd,
    credentials:'same-origin'
  })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'success') loadFaq();
      else alert(data.message);
    });
}

// =============================================
// KHỞI TẠO
// =============================================
document.addEventListener('DOMContentLoaded', function() {
  loadRequests();
  // Auto-refresh chat list khi đang ở tab chat
  setInterval(() => {
    const chatTab = document.getElementById('tab-chats');
    if (chatTab && chatTab.classList.contains('active')) {
      loadChatWaitingList();
    }
  }, 4000);
});
</script>
</body>
</html>
