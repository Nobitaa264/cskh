// CSRF Token & trạng thái đăng nhập toàn cục
let csrfToken = "";
let isUserLoggedIn = false;

function escHtml(str) {
  if (str === null || str === undefined) return "";
  return String(str)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

async function ensureCsrfToken() {
  if (csrfToken) return csrfToken;
  try {
    const res = await fetch("user_auth.php?action=check_session", {
      credentials: "same-origin",
    });
    const data = await res.json();
    if (data.csrf_token) csrfToken = data.csrf_token;
  } catch (e) {}
  return csrfToken;
}

// 1. TƯƠNG TÁC NGHIÊNG CARD 3D
document.querySelectorAll(".card").forEach((card) => {
  card.addEventListener("mousemove", (e) => {
    const rect = card.getBoundingClientRect();
    const x = e.clientX - rect.left - rect.width / 2;
    const y = e.clientY - rect.top - rect.height / 2;
    card.style.transform = `perspective(1000px) rotateX(${(-y / rect.height) * 6}deg) rotateY(${(x / rect.width) * 6}deg) translateY(-4px)`;
  });

  card.addEventListener("mouseleave", () => {
    card.style.transform =
      "perspective(1000px) rotateX(0deg) rotateY(0deg) translateY(0px)";
  });
});

// TẢI DANH SÁCH XE TỪ BẢNG `xe` VÀO SELECT BOX
document.addEventListener("DOMContentLoaded", function () {
  const carSelect = document.getElementById("carModelSelect");
  if (carSelect) {
    fetch("get_cars.php")
      .then((res) => res.json())
      .then((res) => {
        if (res.status === "success" && res.data.length > 0) {
          carSelect.innerHTML =
            '<option value="">Chọn mẫu xe bạn quan tâm</option>';
          res.data.forEach((car) => {
            const opt = document.createElement("option");
            opt.value = car.ten_xe;
            const priceTrieu = Math.round(Number(car.gia_ban) / 1000000);
            opt.textContent = `${car.ten_xe} (~${priceTrieu} triệu)`;
            carSelect.appendChild(opt);
          });
          const otherOpt = document.createElement("option");
          otherOpt.value = "Dòng xe khác";
          otherOpt.textContent = "Dòng xe khác / Chưa rõ";
          carSelect.appendChild(otherOpt);
        }
      })
      .catch(() => {});
  }
});

// 2. FORM KHÁCH HÀNG: GỬI YÊU CẦU
document
  .getElementById("frmContact")
  .addEventListener("submit", function (event) {
    event.preventDefault();
    if (!isUserLoggedIn) {
      alert("Vui lòng đăng ký hoặc đăng nhập tài khoản trước khi gửi yêu cầu hỗ trợ!");
      openUserLoginModal("register");
      return;
    }

    let formData = new FormData(this);
    let submitBtn = this.querySelector(".btn-submit");
    let originalBtnText = submitBtn.innerText;

    submitBtn.innerText = "Đang gửi...";
    submitBtn.disabled = true;

    ensureCsrfToken().then((token) => {
      fetch("submit_contact.php", {
        method: "POST",
        headers: { "X-CSRF-Token": token },
        body: formData,
        credentials: "same-origin",
      })
        .then((response) => response.json())
        .then((data) => {
          if (data.status === "success") {
            alert(
              data.message + "\n\nMã tra cứu của bạn là: " + data.request_code,
            );
            document.getElementById("frmContact").reset();
            document.getElementById("searchCode").value = data.request_code;
          } else if (data.status === "unauthorized") {
            alert(data.message);
            openUserLoginModal("register");
          } else {
            alert("Lỗi: " + data.message);
          }
        })
        .catch(() => {
          alert("Có lỗi xảy ra khi kết nối máy chủ!");
        })
        .finally(() => {
          submitBtn.innerText = originalBtnText;
          submitBtn.disabled = false;
        });
    });
  });

// 3. KHÁCH HÀNG: TRA CỨU MÃ YÊU CẦU
document.addEventListener("DOMContentLoaded", function () {
  const frmSearch = document.getElementById("frmSearch");
  if (frmSearch) {
    frmSearch.addEventListener("submit", function (e) {
      e.preventDefault();
      const codeInput = document.getElementById("searchCode");
      const code = codeInput ? codeInput.value.trim() : "";
      const resultBox = document.getElementById("searchResult");

      if (!code) {
        alert("Vui lòng nhập mã yêu cầu!");
        return;
      }

      fetch("get_request_detail.php?code=" + encodeURIComponent(code), {
        credentials: "same-origin",
      })
        .then((res) => res.json())
        .then((data) => {
          resultBox.style.display = "block";
          if (data.status === "success") {
            const req = data.data;
            let badgeColor =
              req.status === "Chưa xử lý"
                ? "#ef4444"
                : req.status === "Đang xử lý"
                  ? "#f59e0b"
                  : "#10b981";

            let html = `
              <div style="margin-bottom: 12px; border-bottom: 1px solid rgba(255,255,255,0.15); padding-bottom: 10px;">
                <div style="font-size:0.95rem; color:#fff;"><strong>Mã YC:</strong> <span style="color:#a29bfe; font-weight:bold;">#${escHtml(req.request_code)}</span></div>
                <div style="font-size:0.9rem; color:#cbd5e1; margin-top:4px;"><strong>Trạng thái:</strong> <span style="color:${badgeColor}; font-weight:bold;">${escHtml(req.status)}</span></div>
              </div>
            `;

            let hasReplies = false;

            if (req.replies_list && req.replies_list.length > 0) {
              hasReplies = true;
              html +=
                '<div style="margin-top:10px;"><strong style="color:#a29bfe; font-size:0.9rem;">Phản hồi từ AutoCare:</strong></div>';
              req.replies_list.forEach((rp) => {
                html += `
                  <div style="background: rgba(255, 255, 255, 0.08); padding: 10px 12px; border-radius: 8px; margin-top: 8px; border: 1px solid rgba(255,255,255,0.1);">
                    <div style="font-size:0.78rem; color:#94a3b8; display:flex; justify-content:space-between;">
                      <span><i class="fas fa-headset"></i> ${escHtml(rp.admin_name)}</span>
                      <span>${escHtml(rp.created_at)}</span>
                    </div>
                    <p style="margin-top:5px; color:#fff; font-size:0.9rem; line-height:1.4;">${escHtml(rp.reply_content)}</p>
                  </div>
                `;
              });
            } else if (
              req.response_content &&
              req.response_content.trim() !== ""
            ) {
              hasReplies = true;
              html += `
                <div style="margin-top:10px;"><strong style="color:#a29bfe; font-size:0.9rem;">Phản hồi từ AutoCare:</strong></div>
                <div style="background: rgba(255, 255, 255, 0.08); padding: 10px 12px; border-radius: 8px; margin-top: 8px; border: 1px solid rgba(255,255,255,0.1);">
                  <p style="color:#fff; font-size:0.9rem; line-height:1.4;">${escHtml(req.response_content)}</p>
                </div>
              `;
            }

            if (!hasReplies) {
              html += `
                <div style="background: rgba(255, 255, 255, 0.04); padding: 10px; border-radius: 8px; margin-top: 8px; text-align: center;">
                  <p style="color:#cbd5e1; font-size:0.85rem; margin:0;"><em>Yêu cầu của bạn đã tiếp nhận và đang đợi bộ phận CSKH phản hồi.</em></p>
                </div>
              `;
            }

            resultBox.innerHTML = html;
          } else {
            resultBox.innerHTML = `<p style="color:#ef4444; font-size:0.9rem; margin:0;"><i class="fas fa-exclamation-circle"></i> ${escHtml(data.message || "Không tìm thấy thông tin!")}</p>`;
          }
        })
        .catch(() => {
          resultBox.style.display = "block";
          resultBox.innerHTML =
            '<p style="color:#ef4444; font-size:0.9rem; margin:0;">Lỗi kết nối tra cứu!</p>';
        });
    });
  }
});

// 4. KHUNG CHATBOT FAQ & QUICK REPLIES
let lastMsgCount = 0;

function toggleChat() {
  const box = document.getElementById("ai-chat-box");
  if (box) {
    box.classList.toggle("hidden");
    if (!box.classList.contains("hidden")) {
      checkNewMessages();
    }
  }
}

function sendChatMessage() {
  const input = document.getElementById("chatInput");
  if (!input) return;
  const msgText = input.value.trim();
  if (!msgText) return;

  appendMessage("user", msgText);
  input.value = "";

  let formData = new FormData();
  formData.append("action", "send_message");
  formData.append("message", msgText);

  ensureCsrfToken().then((token) => {
    fetch("chat_api.php", {
      method: "POST",
      headers: { "X-CSRF-Token": token },
      body: formData,
      credentials: "same-origin",
    })
      .then((res) => res.json())
      .then((data) => {
        if (data.status === "success") {
          if (data.reply) {
            appendMessage("bot", data.reply);
          }
          checkNewMessages();
        } else {
          appendMessage("bot", "Xin lỗi, đã có lỗi kết nối xảy ra!");
        }
      })
      .catch(() => {
        appendMessage("bot", "Không thể kết nối máy chủ hỗ trợ!");
      });
  });
}

function sendQuickReply(text) {
  const input = document.getElementById("chatInput");
  if (input) {
    input.value = text;
    sendChatMessage();
  }
}

function handleChatKeyPress(event) {
  if (event.key === "Enter") {
    sendChatMessage();
  }
}

function appendMessage(sender, text) {
  const container = document.getElementById("chatMessages");
  if (!container) return;

  const msgDiv = document.createElement("div");
  msgDiv.className = `msg ${sender === "user" ? "user-msg" : "bot-msg"}`;
  msgDiv.innerText = text;

  container.appendChild(msgDiv);
  container.scrollTop = container.scrollHeight;
}

function requestHumanSupport() {
  const msgText = "Tôi muốn gặp nhân viên tư vấn trực tiếp";
  appendMessage("user", msgText);

  let formData = new FormData();
  formData.append("action", "send_message");
  formData.append("message", msgText);

  ensureCsrfToken().then((token) => {
    fetch("chat_api.php", {
      method: "POST",
      headers: { "X-CSRF-Token": token },
      body: formData,
      credentials: "same-origin",
    })
      .then((res) => res.json())
      .then((data) => {
        if (data.status === "success" && data.reply) {
          appendMessage("bot", data.reply);
          checkNewMessages();
        }
      })
      .catch(() => {
        appendMessage("bot", "Lỗi kết nối máy chủ!");
      });
  });
}

function checkNewMessages() {
  const box = document.getElementById("ai-chat-box");
  if (!box || box.classList.contains("hidden")) return;

  fetch("chat_api.php?action=get_history", { credentials: "same-origin" })
    .then((res) => res.json())
    .then((res) => {
      if (res.status === "success" && res.data && res.data.length > 0) {
        if (res.data.length !== lastMsgCount) {
          const container = document.getElementById("chatMessages");
          container.innerHTML = "";
          res.data.forEach((msg) => {
            let sender = msg.sender_type === "customer" ? "user" : "bot";
            let prefix =
              msg.sender_type === "employee" ? "👨‍💼 Nhân viên CSKH: " : "";
            appendMessage(sender, prefix + msg.message_content);
          });
          lastMsgCount = res.data.length;
        }
      }
    })
    .catch(() => {});
}

setInterval(checkNewMessages, 3000);

// =========================================================
// 5. ĐĂNG NHẬP, ĐĂNG KÝ & PHÂN QUYỀN TỰ ĐỘNG (KHÁCH HÀNG / ADMIN)
// =========================================================

function switchAuthTab(tab) {
  const loginBox = document.getElementById("loginBox");
  const registerBox = document.getElementById("registerBox");
  if (!loginBox || !registerBox) return;
  if (tab === "register") {
    loginBox.style.display = "none";
    registerBox.style.display = "block";
  } else {
    loginBox.style.display = "block";
    registerBox.style.display = "none";
  }
}

function openUserLoginModal(tab = "login") {
  switchAuthTab(tab);
  const modal = document.getElementById("userLoginModal");
  if (modal) modal.style.display = "flex";
}

function closeUserLoginModal() {
  const modal = document.getElementById("userLoginModal");
  if (modal) modal.style.display = "none";
}

function updateUserUI(user, role) {
  const topActions = document.getElementById("topAuthActions");
  const authNotice = document.getElementById("contactAuthNotice");
  if (authNotice) authNotice.style.display = "none";
  isUserLoggedIn = true;
  if (!topActions || !user) return;

  if (role === "admin") {
    topActions.innerHTML = `
      <span style="color: #f8fafc; font-size: 0.9rem;">
        <i class="fas fa-user-shield" style="color: #a29bfe;"></i> <strong>${escHtml(user.full_name)}</strong>
      </span>
      <a href="admin_dashboard.php" class="btn-submit" style="width: auto; padding: 8px 16px !important; font-size: 0.85rem !important; text-decoration: none;">
        Vào trang Quản trị
      </a>
      <button type="button" onclick="logoutUser()" style="padding: 7px 14px; border-radius: 10px; background: rgba(239, 68, 68, 0.2); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; cursor: pointer; font-size: 0.85rem;">
        Đăng xuất
      </button>
    `;
  } else {
    topActions.innerHTML = `
      <span style="color: #f8fafc; font-size: 0.9rem;">
        <i class="fas fa-user-check" style="color: #10b981;"></i> Xin chào, <strong>${escHtml(user.full_name)}</strong>
      </span>
      <button type="button" onclick="showMyRequests()" style="padding: 7px 14px; border-radius: 10px; background: rgba(162, 155, 254, 0.18); border: 1px solid rgba(162, 155, 254, 0.4); color: #e2e8f0; cursor: pointer; font-size: 0.85rem;">
        <i class="fas fa-list-alt"></i> Yêu cầu của tôi
      </button>
      <button type="button" onclick="logoutUser()" style="padding: 7px 14px; border-radius: 10px; background: rgba(239, 68, 68, 0.2); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; cursor: pointer; font-size: 0.85rem;">
        Đăng xuất
      </button>
    `;

    // Tự động điền sẵn họ tên, SĐT, email vào biểu mẫu liên hệ
    const nameInput = document.getElementById("contactFullname");
    const phoneInput = document.getElementById("contactPhone");
    const emailInput = document.getElementById("contactEmail");
    if (nameInput && !nameInput.value) nameInput.value = user.full_name || "";
    if (phoneInput && !phoneInput.value) phoneInput.value = user.phone || "";
    if (emailInput && !emailInput.value) emailInput.value = user.email || "";
  }
}

document.addEventListener("DOMContentLoaded", function () {
  fetch("user_auth.php?action=check_session", { credentials: "same-origin" })
    .then((res) => res.json())
    .then((data) => {
      if (data.csrf_token) csrfToken = data.csrf_token;
      if (data.status === "logged_in") {
        updateUserUI(data.user, data.role);
      }
    })
    .catch(() => {});

  const frmUserLogin = document.getElementById("frmUserLogin");
  if (frmUserLogin) {
    frmUserLogin.addEventListener("submit", function (e) {
      e.preventDefault();
      const formData = new FormData(this);
      formData.append("action", "login");

      ensureCsrfToken().then((token) => {
        fetch("user_auth.php", {
          method: "POST",
          headers: { "X-CSRF-Token": token },
          body: formData,
          credentials: "same-origin",
        })
          .then((res) => res.json())
          .then((data) => {
            if (data.status === "success") {
              csrfToken = ""; // Làm mới CSRF token theo session mới sau khi đăng nhập
              if (data.role === "admin" && data.redirect) {
                window.location.href = data.redirect;
              } else {
                closeUserLoginModal();
                updateUserUI(data.user, "customer");
                alert(data.message);
              }
            } else {
              alert(data.message || "Đăng nhập thất bại!");
            }
          })
          .catch(() => alert("Lỗi kết nối máy chủ!"));
      });
    });
  }

  const frmUserRegister = document.getElementById("frmUserRegister");
  if (frmUserRegister) {
    frmUserRegister.addEventListener("submit", function (e) {
      e.preventDefault();
      const formData = new FormData(this);
      formData.append("action", "register");
      const submitBtn = this.querySelector(".btn-submit");
      const oldText = submitBtn.innerText;
      submitBtn.innerText = "Đang xử lý...";
      submitBtn.disabled = true;

      ensureCsrfToken().then((token) => {
        fetch("user_auth.php", {
          method: "POST",
          headers: { "X-CSRF-Token": token },
          body: formData,
          credentials: "same-origin",
        })
          .then((res) => res.json())
          .then((data) => {
            if (data.status === "success") {
              csrfToken = ""; // Làm mới CSRF token theo session mới sau khi đăng ký
              this.reset();
              closeUserLoginModal();
              updateUserUI(data.user, "customer");
              alert(data.message);
            } else {
              alert(data.message || "Đăng ký thất bại!");
            }
          })
          .catch(() => alert("Lỗi kết nối máy chủ!"))
          .finally(() => {
            submitBtn.innerText = oldText;
            submitBtn.disabled = false;
          });
      });
    });
  }
});

function showMyRequests() {
  const resultBox = document.getElementById("searchResult");
  if (!resultBox) return;

  fetch("get_requests.php?scope=mine", { credentials: "same-origin" })
    .then((res) => res.json())
    .then((data) => {
      resultBox.style.display = "block";
      if (data.status !== "success") {
        resultBox.innerHTML = `<p style="color:#ef4444;font-size:0.9rem;margin:0">${escHtml(data.message || "Không thể tải danh sách yêu cầu!")}</p>`;
        return;
      }
      if (!data.data || data.data.length === 0) {
        resultBox.innerHTML = '<p style="color:#cbd5e1;font-size:0.9rem;margin:0">Bạn chưa gửi yêu cầu hỗ trợ nào.</p>';
        return;
      }
      let html = '<div style="margin-bottom:8px"><strong style="color:#a29bfe;font-size:0.92rem">Danh sách yêu cầu của bạn:</strong></div>';
      data.data.forEach((req) => {
        const badgeColor = req.status === "Chưa xử lý" ? "#ef4444" : req.status === "Đang xử lý" ? "#f59e0b" : "#10b981";
        html += `
          <div style="background:rgba(255,255,255,0.06);padding:10px 12px;border-radius:8px;margin-top:8px;border:1px solid rgba(255,255,255,0.1);display:flex;justify-content:space-between;align-items:center;gap:10px">
            <div>
              <div style="font-size:0.88rem;color:#fff"><strong>#${escHtml(req.request_code)}</strong> · <span style="color:${badgeColor};font-weight:600">${escHtml(req.status)}</span></div>
              <div style="font-size:0.8rem;color:#cbd5e1;margin-top:2px">${escHtml(req.content).slice(0, 70)}</div>
            </div>
            <button type="button" class="btn-sm btn-primary" style="width:auto !important;padding:6px 12px !important;font-size:0.8rem !important;white-space:nowrap" onclick="inspectMyRequest('${escHtml(req.request_code)}')">Xem</button>
          </div>
        `;
      });
      resultBox.innerHTML = html;
      resultBox.scrollIntoView({ behavior: "smooth", block: "nearest" });
    })
    .catch(() => {
      resultBox.style.display = "block";
      resultBox.innerHTML = '<p style="color:#ef4444;font-size:0.9rem;margin:0">Lỗi kết nối máy chủ!</p>';
    });
}

function inspectMyRequest(code) {
  const codeInput = document.getElementById("searchCode");
  const frmSearch = document.getElementById("frmSearch");
  if (codeInput && frmSearch) {
    codeInput.value = code;
    frmSearch.dispatchEvent(new Event("submit", { cancelable: true }));
  }
}

function logoutUser() {
  ensureCsrfToken().then((token) => {
    const fd = new FormData();
    fd.append("action", "logout");
    fetch("user_auth.php", {
      method: "POST",
      headers: { "X-CSRF-Token": token },
      body: fd,
      credentials: "same-origin",
    })
      .then((res) => res.json())
      .then(() => {
        window.location.reload();
      });
  });
}
