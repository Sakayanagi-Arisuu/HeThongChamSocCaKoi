// assets/js/community/check_user_ban.js
// ================== USER BAN CHECKER MODULE ==================
// Kiểm tra và hiển thị thông tin khi user bị cấm

const BAN_CHECK_API = '/HeThongChamSocCaKoi/backend/api/community/admin/get_ban_info.php';

class UserBanChecker {
    constructor() {
        this.isChecking = false;
        this.banModal = null;
        this.banStatusBar = null;
        this.currentBanData = null;
        
        // Tự động khởi động khi load
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => this.init());
        } else {
            setTimeout(() => this.init(), 500);
        }
    }

    async init() {
        console.log('🟡 Initializing User Ban Checker...');
        
        // KHÔNG kiểm tra ban status khi trang load nữa
        // Chỉ setup interceptors
        
        // Intercept các hành động
        this.setupInterceptors();
        
        // Setup click cho thông báo
        this.setupNotificationClick();
    }

    // Sửa hàm checkBanStatus - chỉ check
    async checkBanStatus(checkType = 'post_only') {
        if (this.isChecking) return null;
        
        this.isChecking = true;
        
        try {
            console.log('🔍 Checking ban status for:', checkType);
            
            const response = await fetch(`${BAN_CHECK_API}?check_type=${checkType}&_=${Date.now()}`, {
                method: 'GET',
                credentials: 'include'
            });
            
            if (!response.ok) {
                console.warn(`⚠️ Ban check API returned ${response.status}`);
                return null;
            }
            
            const data = await response.json();
            console.log('🟡 Ban check result:', data);
            
            if (data.success && data.has_ban) {
                this.currentBanData = data;
                return data;
            }
            
            return null;
        } catch (error) {
            console.error('❌ Error checking ban status:', error);
            return null;
        } finally {
            this.isChecking = false;
        }
    }

    // Hàm kiểm tra và HIỂN THỊ MODAL NGAY nếu bị cấm
    async checkAndShowBanModal(checkType = 'post_only') {
        const banData = await this.checkBanStatus(checkType);
        
        if (banData && banData.should_block) {
            // Hiển thị modal ngay lập tức
            this.showBanModal(banData);
            return false; // Không cho phép hành động
        }
        
        // Nếu có ban nhưng không ảnh hưởng đến hành động này
        if (banData && banData.has_ban && !banData.should_block) {
            // KHÔNG hiển thị gì cả
            console.log(`ℹ️ Có ban ${banData.ban_info.ban_type} nhưng không ảnh hưởng đến ${checkType}`);
            return true; // Vẫn cho phép hành động
        }
        
        return true; // Cho phép hành động
    }

    // Hàm chỉ hiển thị status bar (không dùng nữa cho intercept, chỉ dùng cho notification)
    showBanStatusBar(banData, isBlocking = true) {
        // Xóa thanh cũ nếu có
        this.hideBanStatusBar();
        
        const ban = banData.ban_info;
        const display = banData.display_info;
        
        this.banStatusBar = document.createElement('div');
        this.banStatusBar.className = `user-ban-status-bar ${isBlocking ? 'blocking' : 'warning'}`;
        this.banStatusBar.innerHTML = `
            <div class="ban-status-content">
                <span class="material-icons">${isBlocking ? 'block' : 'warning'}</span>
                <span class="ban-status-text">
                    ${display.main_message}
                    ${isBlocking ? ' (Đang bị hạn chế)' : ''}
                </span>
                <a href="javascript:void(0)" class="ban-status-details" onclick="if(window.userBanChecker) window.userBanChecker.showBanModal()">
                    Xem chi tiết
                </a>
            </div>
            <button class="ban-status-close" onclick="if(window.userBanChecker) window.userBanChecker.hideBanStatusBar()">
                <span class="material-icons">close</span>
            </button>
        `;
        
        document.body.insertBefore(this.banStatusBar, document.body.firstChild);
        
        // Tự động ẩn sau 10 giây
        setTimeout(() => this.hideBanStatusBar(), 10000);
    }

    hideBanStatusBar() {
        if (this.banStatusBar) {
            this.banStatusBar.remove();
            this.banStatusBar = null;
        }
    }

    showBanModal(banData = null) {
        // Xóa modal cũ nếu có
        this.hideBanModal();
        
        const data = banData || this.currentBanData;
        if (!data) return;
        
        const ban = data.ban_info;
        const display = data.display_info;
        
        // Sử dụng warning_message từ API
        const warningMessage = ban.warning_message || 'Tài khoản của bạn đã bị hạn chế quyền đăng bài/bình luận trong cộng đồng.';
        
        this.banModal = document.createElement('div');
        this.banModal.className = 'user-ban-modal-overlay';
        this.banModal.innerHTML = `
            <div class="user-ban-modal">
                <div class="ban-modal-header">
                    <span class="material-icons">gavel</span>
                    <h2>${display.title}</h2>
                    <button class="ban-modal-close" onclick="if(window.userBanChecker) window.userBanChecker.hideBanModal()">×</button>
                </div>
                
                <div class="ban-modal-body">
                    <div class="ban-alert-icon">
                        <span class="material-icons">block</span>
                    </div>
                    
                    <div class="ban-info-section">
                        <div class="ban-info-row">
                            <div class="ban-info-label">📋 Loại cấm:</div>
                            <div class="ban-info-value">
                                <span class="ban-type-badge ${ban.ban_type}">
                                    ${ban.ban_type_text}
                                </span>
                                <small class="ban-remaining-time" style="display: block; margin-top: 5px;">
                                    (Hạn chế ${ban.restriction_text})
                                </small>
                            </div>
                        </div>
                        
                        <div class="ban-info-row">
                            <div class="ban-info-label">📝 Lý do:</div>
                            <div class="ban-info-value">
                                <div class="ban-reason-box">${this.escapeHtml(ban.reason)}</div>
                            </div>
                        </div>
                        
                        <div class="ban-info-row">
                            <div class="ban-info-label">⏱️ Thời hạn:</div>
                            <div class="ban-info-value">
                                <strong>${ban.duration} ngày</strong>
                                <small class="ban-remaining-time">
                                    (Còn lại: ${ban.remaining_days} ngày ${ban.remaining_hours} giờ)
                                </small>
                            </div>
                        </div>
                        
                        <div class="ban-info-row">
                            <div class="ban-info-label">📅 Hết hạn:</div>
                            <div class="ban-info-value">
                                ${this.formatDate(ban.expires_at)}
                            </div>
                        </div>
                        
                        <div class="ban-info-row">
                            <div class="ban-info-label">👮 Người thực hiện:</div>
                            <div class="ban-info-value">
                                ${this.escapeHtml(ban.admin_name || ban.admin_username || 'Quản trị viên')}
                            </div>
                        </div>
                        
                        <div class="ban-info-row">
                            <div class="ban-info-label">🆔 Mã cấm:</div>
                            <div class="ban-info-value">
                                <code class="ban-code">${display.ban_code}</code>
                            </div>
                        </div>
                    </div>
                    
                    <div class="ban-warning-section">
                        <div class="ban-warning-icon">
                            <span class="material-icons">warning</span>
                        </div>
                        <div class="ban-warning-text">
                            <p>${warningMessage}</p>
                            <p>Vui lòng liên hệ quản trị viên nếu có thắc mắc về lệnh cấm này.</p>
                        </div>
                    </div>
                </div>
                
                <div class="ban-modal-footer">
                    <button class="ban-modal-btn secondary" onclick="if(window.userBanChecker) window.userBanChecker.hideBanModal()">
                        <span class="material-icons">check</span>
                        Đã hiểu
                    </button>
                    <button class="ban-modal-btn primary" onclick="if(window.userBanChecker) window.userBanChecker.appealBan(${ban.ban_id})">
                        <span class="material-icons">contact_support</span>
                        Khiếu nại
                    </button>
                </div>
            </div>
        `;
        
        document.body.appendChild(this.banModal);
        document.body.style.overflow = 'hidden';
    }

    hideBanModal() {
        if (this.banModal) {
            this.banModal.remove();
            this.banModal = null;
            document.body.style.overflow = '';
        }
    }

    async appealBan(banId) {
        console.log('🟡 Starting appeal process for ban:', banId);
        
        const reason = prompt('Nhập lý do khiếu nại của bạn:');
        if (reason && reason.trim()) {
            console.log('🟡 Reason:', reason);
            
            try {
                const baseUrl = window.BASE_URL || '/HeThongChamSocCaKoi';
                const apiUrl = `${baseUrl}/backend/api/community/admin/appeal_ban.php`;
                
                console.log('🟡 API URL:', apiUrl);
                
                const formData = new URLSearchParams();
                formData.append('ban_id', banId);
                formData.append('reason', reason);
                
                console.log('🟡 Sending appeal request...');
                
                const response = await fetch(apiUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    credentials: 'include',
                    body: formData.toString()
                });
                
                console.log('🟡 Response status:', response.status);
                
                const responseText = await response.text();
                console.log('🟡 Raw response:', responseText);
                
                let data;
                try {
                    data = JSON.parse(responseText);
                    console.log('🟡 Parsed data:', data);
                } catch (parseError) {
                    console.error('❌ JSON parse error:', parseError);
                    console.error('❌ Response was:', responseText);
                    throw new Error('Dữ liệu trả về không hợp lệ. Vui lòng thử lại.');
                }
                
                if (data.success) {
                    alert('✅ ' + data.message);
                    this.hideBanModal();
                    
                    if (this.banStatusBar) {
                        const statusText = this.banStatusBar.querySelector('.ban-status-text');
                        if (statusText) {
                            statusText.innerHTML += ' <span style="color: #4caf50;">(Đã gửi khiếu nại)</span>';
                        }
                    }
                    
                    if (this.currentBanData) {
                        this.currentBanData.ban_info.appeal_status = 'pending';
                    }
                } else {
                    alert('❌ Lỗi: ' + (data.error || 'Không thể gửi khiếu nại'));
                }
            } catch (error) {
                console.error('❌ Appeal error:', error);
                alert('❌ Lỗi: ' + (error.message || 'Không thể gửi khiếu nại. Vui lòng thử lại.'));
            }
        } else {
            console.log('🟡 User cancelled or empty reason');
            alert('❌ Vui lòng nhập lý do khiếu nại');
        }
    }

    setupInterceptors() {
        // 1. Intercept form đăng bài chính
        const postForm = document.querySelector('#community-post-form, .post-form');
        if (postForm) {
            postForm.addEventListener('submit', async (e) => {
                const canPost = await this.checkAndShowBanModal('post_only');
                if (!canPost) {
                    e.preventDefault();
                    e.stopPropagation();
                    return false;
                }
            });
        }
        
        // 2. Intercept nút đăng bài
        const postBtn = document.querySelector('#post-submit-btn, .post-submit-btn');
        if (postBtn) {
            postBtn.addEventListener('click', async (e) => {
                const canPost = await this.checkAndShowBanModal('post_only');
                if (!canPost) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            });
        }
        
        // 3. Intercept khi user focus vào input đăng bài
        const postInput = document.querySelector('#community-content, textarea[name="content"]');
        if (postInput) {
            postInput.addEventListener('focus', async () => {
                await this.checkAndShowBanModal('post_only');
            });
            
            // Khi click vào post input cũng kiểm tra
            postInput.addEventListener('click', async () => {
                await this.checkAndShowBanModal('post_only');
            });
        }
        
        // 4. Intercept tất cả form comment
        document.addEventListener('submit', async (e) => {
            if (e.target.matches('.comment-form')) {
                const canComment = await this.checkAndShowBanModal('comment_only');
                if (!canComment) {
                    e.preventDefault();
                    e.stopPropagation();
                    return false;
                }
            }
        });
        
        // 5. Intercept khi user focus vào input comment
        document.addEventListener('focusin', async (e) => {
            if (e.target.matches('.comment-form input[name="comment"], .comment-form textarea')) {
                await this.checkAndShowBanModal('comment_only');
            }
        });
        
        // 6. Intercept khi click vào comment input
        document.addEventListener('click', async (e) => {
            if (e.target.matches('.comment-form input[name="comment"], .comment-form textarea')) {
                await this.checkAndShowBanModal('comment_only');
            }
        });
        
        // 7. Intercept các nút gửi comment riêng lẻ
        document.addEventListener('click', async (e) => {
            const commentBtn = e.target.closest('.comment-submit-btn, .btn-comment, button[type="submit"]');
            if (commentBtn && commentBtn.closest('.comment-form')) {
                const canComment = await this.checkAndShowBanModal('comment_only');
                if (!canComment) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            }
        });
        
        // 8. Override hàm submitComment trong community-main.js nếu có
        this.overrideCommentFunction();
    }

    overrideCommentFunction() {
        if (typeof window.submitComment === 'function') {
            const originalSubmitComment = window.submitComment;
            window.submitComment = async function(e, postId) {
                if (window.userBanChecker) {
                    const canComment = await window.userBanChecker.checkAndShowBanModal('comment_only');
                    if (!canComment) {
                        e.preventDefault();
                        return false;
                    }
                }
                return originalSubmitComment.call(this, e, postId);
            };
            console.log('✅ Overridden submitComment function');
        }
    }

    setupNotificationClick() {
        document.addEventListener('click', (e) => {
            const notification = e.target.closest('.notify-item.ban-notification, .notify-item[data-type="user_banned"]');
            if (notification && this.currentBanData) {
                e.preventDefault();
                e.stopPropagation();
                this.showBanModal();
                
                if (typeof window.markNotificationAsRead === 'function') {
                    const notificationId = notification.dataset.notificationId;
                    if (notificationId) {
                        window.markNotificationAsRead(notificationId);
                    }
                }
            }
        });
    }

    // Hàm cũ để tương thích
    async checkAction(actionType) {
        return await this.checkAndShowBanModal(actionType);
    }

    isUserTryingAction(actionType) {
        const activeElement = document.activeElement;
        const isPostInput = activeElement?.matches('#community-content, textarea[name="content"]');
        const isCommentInput = activeElement?.matches('.comment-form input[name="comment"], .comment-form textarea');
        
        if (actionType === 'post_only' && isPostInput) return true;
        if (actionType === 'comment_only' && isCommentInput) return true;
        return false;
    }

    // Utility functions
    escapeHtml(text) {
        if (text === null || text === undefined) return "";
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text).replace(/[&<>"']/g, function(m) {
            return map[m];
        });
    }

    formatDate(dateString) {
        if (!dateString) return 'N/A';
        const date = new Date(dateString);
        return date.toLocaleDateString('vi-VN', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit'
        });
    }
}

// Khởi tạo và gắn vào global
if (typeof window !== 'undefined') {
    window.userBanChecker = new UserBanChecker();
    
    // Export các hàm để sử dụng từ các file JS khác
    window.checkAndShowBanInfo = async function(actionType) {
        if (window.userBanChecker) {
            return await window.userBanChecker.checkAndShowBanModal(actionType);
        }
        return true;
    };
    
    window.showBanModal = function(banData) {
        if (window.userBanChecker) {
            window.userBanChecker.showBanModal(banData);
        }
    };
    
    window.closeBanModal = function() {
        if (window.userBanChecker) {
            window.userBanChecker.hideBanModal();
        }
    };
    
    console.log('✅ User Ban Checker loaded');
}