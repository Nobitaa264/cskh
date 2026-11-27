<?php
require_once 'session_config.php';
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>AutoCare – Tra cứu yêu cầu hỗ trợ</title>
  <link rel="stylesheet" href="style.css"/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
  <style>
    body { background:#0f172a; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
    .track-wrapper { width:100%; max-width:700px; }
    .track-card { background:#1e293b; border-radius:16px; padding:32px; box-shadow:0 20px 60px rgba(0,0,0,0.4); }
    .track-card h1 { color:#fff; font-size:1.5rem; margin-bottom:6px; }
    .track-card p  { color:#94a3b8; font-size:0.9rem; margin-bottom:24px; }
    .search-row { display:flex; gap:10px; margin-bottom:24px; }
    .search-row input {
      flex:1; background:#0f172a; border:1px solid #334155; border-radius:10px;
      color:#e2e8f0; padding:12px 16px; font-size:1rem;
    }
    .search-row input:focus { outline:none; border-color:#6d28d9; }
    .btn-track {
      background:linear-gradient(135deg,#6d28d9,#4f46e5);
      color:#fff; border:none; border-radius:10px;
      padding:12px 24px; font-size:0.95rem; font-weight:600; cursor:pointer;
      white-space:nowrap;
    }
    .result-box { display:none; }
    .status-badge {
      display:inline-block; padding:5px 14px; border-radius:20px;
      font-weight:700; font-size:0.88rem;
    }
    .status-chua { background:#fef2f2; color:#dc2626; }
    .status-dang { background:#fefce8; color:#ca8a04; }
    .status-da   { background:#f0fdf4; color:#16a34a; }
    .info-row { padding:10px 0; border-bottom:1px solid rgba(255,255,255,0.06); font-size:0.9rem; color:#cbd5e1; }
    .info-row strong { color:#94a3b8; display:inline-block; min-width:130px; }
    .reply-card {
      background:rgba(109,40,217,0.12); border-left:3px solid #6d28d9;
      border-radius:0 8px 8px 0; padding:14px 16px; margin-bottom:10px;
    }
    .reply-card .meta { font-size:0.78rem; color:#94a3b8; margin-bottom:6px; }
    .reply-card .body { color:#e2e8f0; font-size:0.9rem; white-space:pre-wrap; }
    .back-link { display:block; text-align:center; margin-top:20px; color:#6d28d9; text-decoration:none; font-size:0.88rem; }
  </style>
</head>
<body>
<div class="track-wrapper">
  <div class="track-card">
    <h1><i class="fas fa-search" style="color:#6d28d9"></i> Tra cứu yêu cầu hỗ trợ</h1>
    <p>Nhập mã yêu cầu được cung cấp sau khi gửi form liên hệ để xem trạng thái và phản hồi từ AutoCare.</p>

    <div class="search-row">
      <input type="text" id="trackCode" placeholder="Nhập mã yêu cầu (VD: LH175104560023)"
             onkeydown="if(event.key==='Enter') trackRequest()">
      <button class="btn-track" onclick="trackRequest()">
        <i class="fas fa-search"></i> Tra cứu
      </button>
    </div>

    <div id="errorMsg" style="color:#ef4444;font-size:0.88rem;margin-bottom:14px;display:none"></div>

    <div id="resultBox" class="result-box">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px">
        <h2 id="resultCode" style="color:#fff;font-size:1.1rem;margin:0"></h2>
        <span id="resultStatus" class="status-badge"></span>
      </div>

      <div id="resultInfo"></div>

      <div style="margin-top:24px">
        <h3 style="color:#a29bfe;font-size:0.95rem;margin-bottom:12px">
          <i class="fas fa-history"></i> Phản hồi từ AutoCare
        </h3>
        <div id="resultReplies">
          <p style="color:#64748b;font-style:italic">Chưa có phản hồi nào.</p>
        </div>
      </div>
    </div>
  </div>
  <a href="index.html" class="back-link"><i class="fas fa-arrow-left"></i> Quay về trang chủ</a>
</div>

<script>
function escHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g,'&amp;').replace(/</g,'&lt;')
    .replace(/>/g,'&gt;');
}

function trackRequest() {
  const code = document.getElementById('trackCode').value.trim();
  const errEl  = document.getElementById('errorMsg');
  const resBox = document.getElementById('resultBox');

  errEl.style.display = 'none';
  resBox.style.display = 'none';

  if (!code) {
    errEl.textContent = 'Vui lòng nhập mã yêu cầu!';
    errEl.style.display = 'block';
    return;
  }

  fetch(`get_request_detail.php?code=${encodeURIComponent(code)}`, { credentials:'same-origin' })
    .then(r => r.json())
    .then(res => {
      if (res.status !== 'success') {
        errEl.textContent = res.message || 'Không tìm thấy mã yêu cầu này!';
        errEl.style.display = 'block';
        return;
      }

      const req = res.data;
      resBox.style.display = 'block';

      document.getElementById('resultCode').innerHTML =
        `<i class="fas fa-ticket-alt" style="color:#6d28d9"></i> Yêu cầu: <strong>${escHtml(req.request_code)}</strong>`;

      const statusEl  = document.getElementById('resultStatus');
      const statusCls = req.status === 'Chưa xử lý' ? 'status-chua'
                      : req.status === 'Đang xử lý'  ? 'status-dang' : 'status-da';
      statusEl.className = `status-badge ${statusCls}`;
      statusEl.textContent = req.status;

      document.getElementById('resultInfo').innerHTML = `
        <div class="info-row"><strong>Khách hàng:</strong> ${escHtml(req.customer_name)}</div>
        <div class="info-row"><strong>Số điện thoại:</strong> ${escHtml(req.phone)}</div>
        <div class="info-row"><strong>Xe quan tâm:</strong> ${escHtml(req.vehicle_interest || '—')}</div>
        <div class="info-row"><strong>Thời gian gửi:</strong> ${escHtml(req.created_at)}</div>
        <div class="info-row" style="border:0"><strong>Nội dung:</strong><br>
          <span style="display:block;margin-top:6px;white-space:pre-wrap">${escHtml(req.content)}</span>
        </div>
      `;

      const replies = req.replies_list || [];
      const repEl   = document.getElementById('resultReplies');
      if (replies.length === 0) {
        repEl.innerHTML = '<p style="color:#64748b;font-style:italic">Chưa có phản hồi nào. AutoCare sẽ liên hệ sớm!</p>';
      } else {
        repEl.innerHTML = replies.map((r, i) => `
          <div class="reply-card">
            <div class="meta">
              <strong>${escHtml(r.admin_name)}</strong> · ${escHtml(r.created_at)} · Phản hồi #${i+1}
            </div>
            <div class="body">${escHtml(r.reply_content)}</div>
          </div>
        `).join('');
      }
    })
    .catch(() => {
      errEl.textContent = 'Lỗi kết nối. Vui lòng thử lại!';
      errEl.style.display = 'block';
    });
}
</script>
</body>
</html>
