<?php
include("../includes/auth_check.php");
include("../config/database.php");

$base_url = "/saltfarm_system";

if (($_SESSION['role'] ?? '') !== 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$target_user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

include("../includes/header.php");
?>

<!-- Phosphor Icons -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   PREMIUM MODERN CHAT INTERFACE
===================================================== */
.chat-container {
    display: flex;
    height: calc(100vh - 120px);
    min-height: 600px;
    max-width: 1200px;
    margin: 0 auto;
    background: #ffffff;
    border-radius: 20px;
    box-shadow: 0 10px 40px -10px rgba(11, 42, 74, 0.08);
    border: 1px solid #e2e8f0;
    overflow: hidden;
    font-family: 'Inter', sans-serif;
}

/* =====================================================
   SIDEBAR (LEFT)
===================================================== */
.chat-sidebar {
    width: 340px;
    border-right: 1px solid #e2e8f0;
    display: flex;
    flex-direction: column;
    background: #ffffff;
    flex-shrink: 0;
}

.chat-sidebar-header {
    padding: 24px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 22px;
    font-weight: 800;
    color: #2B6F9F;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.chat-contact-list {
    flex: 1;
    overflow-y: auto;
    padding: 8px;
}

/* Contact Card */
.chat-contact {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.2s ease;
    position: relative;
    margin-bottom: 4px;
}

.chat-contact:hover {
    background: #f8fafc;
}

.chat-contact.active {
    background: #eff6ff;
}

.chat-contact .avatar {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: #2B6F9F;
    color: #fff;
    display: grid;
    place-items: center;
    font-weight: 700;
    font-size: 18px;
    flex-shrink: 0;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}

.chat-contact .info {
    flex: 1;
    min-width: 0;
}

.chat-contact .name {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 700;
    color: #0f172a;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin-bottom: 2px;
}

.chat-contact .role {
    font-size: 10px;
    font-weight: 800;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: inline-block;
    background: #f1f5f9;
    padding: 2px 6px;
    border-radius: 4px;
}

.chat-contact .preview {
    font-size: 13px;
    color: #64748b;
    margin-top: 6px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.chat-unread-badge {
    background: #ef4444;
    color: #fff;
    font-size: 11px;
    font-weight: 800;
    min-width: 20px;
    height: 20px;
    border-radius: 99px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0 6px;
    position: absolute;
    right: 16px;
    top: 50%;
    transform: translateY(-50%);
}

/* =====================================================
   MAIN AREA (RIGHT)
===================================================== */
.chat-main {
    flex: 1;
    display: flex;
    flex-direction: column;
    background: #f8fafc;
    position: relative;
    min-width: 0;
}

/* Empty State */
.chat-empty-state {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 40px;
    background: #ffffff;
}

.chat-empty-state .icon-box {
    width: 90px;
    height: 90px;
    background: #eff6ff;
    border-radius: 50%;
    display: grid;
    place-items: center;
    margin-bottom: 24px;
}

.chat-empty-state .icon-box i {
    font-size: 42px;
    color: #2B6F9F;
}

.chat-empty-state h3 {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 22px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 8px;
}

.chat-empty-state p {
    font-size: 14.5px;
    color: #64748b;
    max-width: 320px;
    line-height: 1.6;
    margin: 0;
    font-weight: 500;
}

/* Active Chat Header */
.chat-header {
    padding: 16px 24px;
    background: #ffffff;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    gap: 14px;
    box-shadow: 0 4px 10px -5px rgba(0,0,0,0.02);
    z-index: 10;
    cursor: pointer;
    transition: background 0.2s;
}

.chat-header:hover {
    background: #f8fafc;
}

.chat-header .avatar {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #2B6F9F;
    color: #fff;
    display: grid;
    place-items: center;
    font-weight: 700;
    font-size: 16px;
}

.chat-header .name {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 17px;
    font-weight: 800;
    color: #0f172a;
}

.chat-header .role {
    font-size: 11px;
    color: #64748b;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-top: 2px;
}

/* Messages Area */
.chat-messages {
    flex: 1;
    padding: 24px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 16px;
    background: #f8fafc;
}

/* Bubbles */
.msg-row {
    display: flex;
    width: 100%;
}

.msg-row.me {
    justify-content: flex-end;
}

.msg-row.them {
    justify-content: flex-start;
}

.msg-bubble {
    max-width: 70%;
    padding: 12px 18px;
    border-radius: 18px;
    font-size: 14.5px;
    line-height: 1.5;
    position: relative;
    box-shadow: 0 2px 5px rgba(0,0,0,0.02);
}

.msg-row.them .msg-bubble {
    background: #ffffff;
    color: #0f172a;
    border: 1px solid #e2e8f0;
    border-bottom-left-radius: 4px;
}

.msg-row.me .msg-bubble {
    background: #2B6F9F;
    color: #ffffff;
    border-bottom-right-radius: 4px;
    box-shadow: 0 4px 12px rgba(43, 111, 159, 0.2);
}

.msg-time {
    display: block;
    font-size: 10px;
    margin-top: 6px;
    font-weight: 500;
    opacity: 0.7;
    text-align: right;
}

.msg-row.them .msg-time {
    color: #94a3b8;
}

.msg-row.me .msg-time {
    color: #e0f2fe;
}

/* Input Area */
.chat-input-area {
    padding: 20px 24px;
    background: #ffffff;
    border-top: 1px solid #e2e8f0;
}

.chat-input-wrapper {
    display: flex;
    align-items: center;
    gap: 12px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 99px;
    padding: 6px 6px 6px 20px;
    transition: all 0.2s;
}

.chat-input-wrapper:focus-within {
    background: #ffffff;
    border-color: #2B6F9F;
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}

.chat-input-wrapper input {
    flex: 1;
    border: none;
    background: transparent;
    outline: none;
    font-size: 14.5px;
    color: #0f172a;
    font-family: 'Inter', sans-serif;
}

.chat-input-wrapper input::placeholder {
    color: #94a3b8;
}

.chat-send-btn {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #2B6F9F;
    color: #fff;
    border: none;
    display: grid;
    place-items: center;
    cursor: pointer;
    transition: all 0.2s;
    flex-shrink: 0;
}

.chat-send-btn:hover {
    background: #1e567d;
    transform: scale(1.05);
}

.chat-send-btn i {
    font-size: 18px;
    margin-left: -2px;
}

/* Hide states */
[hidden] {
    display: none !important;
}

@media (max-width: 768px) {
    .chat-container {
        flex-direction: column;
        height: calc(100vh - 100px);
        border-radius: 0;
        border: none;
    }
    .chat-sidebar {
        width: 100%;
        height: 100%;
        border-right: none;
    }
    .chat-main {
        display: none; 
    }
    .chat-container.show-chat .chat-sidebar {
        display: none;
    }
    .chat-container.show-chat .chat-main {
        display: flex;
    }
}
</style>

<div class="chat-container" id="chatContainer">
    <!-- SIDEBAR -->
    <div class="chat-sidebar">
        <div class="chat-sidebar-header">
            <i class="ph-fill ph-chat-circle-text"></i> Messages
        </div>
        <div class="chat-contact-list" id="contactList">
            <!-- Contacts will be loaded via AJAX -->
            <div style="text-align: center; padding: 20px; color: #94a3b8; font-size: 13px;">Loading chats...</div>
        </div>
    </div>

    <!-- MAIN AREA -->
    <div class="chat-main">
        
        <!-- Empty State (No Chat Selected) -->
        <div class="chat-empty-state" id="chatEmptyState">
            <div class="icon-box">
                <i class="ph-fill ph-chat-teardrop-text"></i>
            </div>
            <h3>Your Messages</h3>
            <p>Select a conversation from the sidebar to start chatting with buyers or sellers.</p>
        </div>

        <!-- Active Chat View -->
        <div id="activeChatView" class="chat-active-view" style="display: flex; flex-direction: column; height: 100%;" hidden>
            
            <!-- Header (Now Clickable) -->
            <div class="chat-header" id="chatHeader" title="Click to view profile">
                <div class="avatar" id="chatHeaderAvatar">S</div>
                <div>
                    <div class="name" id="chatHeaderName">Seller Name</div>
                    <div class="role" id="chatHeaderRole">SELLER</div>
                </div>
            </div>

            <!-- Messages -->
            <div class="chat-messages" id="chatMessages">
                <!-- Messages loaded here -->
            </div>

            <!-- Input -->
            <div class="chat-input-area">
                <form class="chat-input-wrapper" id="chatForm">
                    <input type="text" id="chatInput" placeholder="Type your message here..." autocomplete="off">
                    <button type="submit" class="chat-send-btn">
                        <i class="ph-fill ph-paper-plane-right"></i>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const contactList = document.getElementById('contactList');
    const chatMessages = document.getElementById('chatMessages');
    const chatInput = document.getElementById('chatInput');
    const chatForm = document.getElementById('chatForm');
    const emptyState = document.getElementById('chatEmptyState');
    const activeChatView = document.getElementById('activeChatView');
    const chatContainer = document.getElementById('chatContainer');
    
    const chatHeaderName = document.getElementById('chatHeaderName');
    const chatHeaderRole = document.getElementById('chatHeaderRole');
    const chatHeaderAvatar = document.getElementById('chatHeaderAvatar');
    const chatHeader = document.getElementById('chatHeader');

    let currentContactId = 0;
    let currentContactRole = '';
    let messageInterval = null;
    let contactInterval = null;
    
    const urlParams = new URLSearchParams(window.location.search);
    const targetUserId = urlParams.get('user_id');

    // Fetch Contacts
    function loadContacts() {
        const formData = new FormData();
        formData.append('action', 'fetch_contacts');
        if (targetUserId) formData.append('target_id', targetUserId);

        fetch('chat_ajax.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (!data.success) return;
                contactList.innerHTML = '';
                
                if (data.contacts.length === 0) {
                    contactList.innerHTML = '<div style="text-align: center; padding: 20px; color: #94a3b8; font-size: 13px;">No conversations yet.</div>';
                    return;
                }

                let targetContactExists = false;

                data.contacts.forEach(contact => {
                    const initial = contact.name.charAt(0).toUpperCase();
                    const isActive = currentContactId === contact.id ? 'active' : '';
                    
                    if (targetUserId && parseInt(targetUserId) === contact.id) {
                        targetContactExists = true;
                        setTimeout(() => openChat(contact.id, contact.name, contact.role), 100);
                    }

                    const div = document.createElement('div');
                    div.className = `chat-contact ${isActive}`;
                    div.dataset.id = contact.id;
                    div.dataset.name = contact.name;
                    div.dataset.role = contact.role;

                    let unreadHtml = contact.unread > 0 ? `<div class="chat-unread-badge">${contact.unread}</div>` : '';

                    div.innerHTML = `
                        <div class="avatar">${initial}</div>
                        <div class="info">
                            <div class="name">${contact.name}</div>
                            <div class="role">${contact.role}</div>
                            <div class="preview">${contact.last_message}</div>
                        </div>
                        ${unreadHtml}
                    `;

                    div.addEventListener('click', () => openChat(contact.id, contact.name, contact.role));
                    contactList.appendChild(div);
                });
            })
            .catch(err => console.error('Error loading contacts:', err));
    }

    // Open Chat
    function openChat(id, name, role) {
        currentContactId = id;
        currentContactRole = role; 
        
        document.querySelectorAll('.chat-contact').forEach(el => {
            el.classList.toggle('active', parseInt(el.dataset.id) === id);
            const badge = el.querySelector('.chat-unread-badge');
            if (badge) badge.remove();
        });

        emptyState.hidden = true;
        activeChatView.hidden = false;
        chatContainer.classList.add('show-chat');

        chatHeaderName.textContent = name;
        chatHeaderRole.textContent = role;
        chatHeaderAvatar.textContent = name.charAt(0).toUpperCase();

        // Set Tooltip
        chatHeader.title = role === 'Seller' ? 'Click to view Farm Profile' : 'Click to view User Profile';

        const newUrl = new URL(window.location);
        newUrl.searchParams.set('user_id', id);
        window.history.replaceState({}, '', newUrl);

        loadMessages(id);

        if (messageInterval) clearInterval(messageInterval);
        messageInterval = setInterval(() => loadMessages(id, true), 3000);
        
        chatInput.focus();
    }

    // --- HEADER CLICK LOGIC (FIXED PATHS) ---
    chatHeader.addEventListener('click', function() {
        if (!currentContactId) return;

        if (currentContactRole === 'Seller') {
              fetch(`get_farm_id.php?farmer_id=${currentContactId}`)
                .then(res => res.json())
                .then(data => {
                                       if (data.success && data.farm_id) {
                                                window.location.href = `browse/farm_view.php?farm_id=${data.farm_id}`;
                    } else {                       
            saltAlert('This seller has not set up a farm profile yet.', 'Farm Not Available', 'warning');
                    }
                })
                .catch(err => {
                    console.error(err);                   
            saltAlert('Something went wrong while fetching the farm details.', 'Error', 'error');
                });
        } else {
           saltAlert('Viewing Buyer profiles is not available.', 'Notice', 'info');
        }
    });
    // --------------------------

    // Load Messages
    function loadMessages(contactId, isPolling = false) {
        const formData = new FormData();
        formData.append('action', 'fetch_messages');
        formData.append('contact_id', contactId);

        fetch('chat_ajax.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (!data.success) return;
                
                const currentHtml = chatMessages.innerHTML;
                let newHtml = '';

                if (data.messages.length === 0) {
                    newHtml = '<div style="text-align: center; color: #94a3b8; font-size: 13px; margin-top: 20px;">No messages yet. Say hi!</div>';
                } else {
                    data.messages.forEach(msg => {
                        const rowClass = msg.is_me ? 'me' : 'them';
                        newHtml += `
                            <div class="msg-row ${rowClass}">
                                <div class="msg-bubble">
                                    ${msg.message}
                                    <span class="msg-time">${msg.time}</span>
                                </div>
                            </div>
                        `;
                    });
                }

                if (currentHtml !== newHtml) {
                    chatMessages.innerHTML = newHtml;
                    chatMessages.scrollTop = chatMessages.scrollHeight;
                }
            })
            .catch(err => console.error('Error loading messages:', err));
    }

    // Send Message
    chatForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const message = chatInput.value.trim();
        if (!message || !currentContactId) return;

        chatInput.value = '';
        
        const formData = new FormData();
        formData.append('action', 'send_message');
        formData.append('receiver_id', currentContactId);
        formData.append('message', message);

        fetch('chat_ajax.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    loadMessages(currentContactId);
                } else {               
            saltAlert('Failed to send message.', 'Message Failed', 'error');
                }
            })
            .catch(err => console.error('Error sending message:', err));
    });

    loadContacts();
    
    contactInterval = setInterval(() => {
        if (document.activeElement !== chatInput) {
            loadContacts();
        }
    }, 10000);
});
</script>

<?php include("../includes/footer.php"); ?>