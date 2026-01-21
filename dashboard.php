<?php
include "config/db.php";
if (!isset($_SESSION['user'])) {
    header("Location: auth/login.php");
    exit;   
}
$currentUser = $_SESSION['user'];
$currentRole = isset($currentUser['role']) ? $currentUser['role'] : 'user';
$currentName = isset($currentUser['username']) ? $currentUser['username'] : 'User';

// Ambil daftar support duty (role support)
$supportDuty = [];
$result = $conn->query("SELECT username FROM users WHERE role='support'");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $supportDuty[] = $row['username'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LocalChat Ticketing</title>
    <link rel="stylesheet" href="assets/style.css">
</head>

<body class="dashboard-body">
    <div class="app-shell">
        <header class="topbar">
            <div>
                <p class="eyebrow">Ticketing & Realtime Chat</p>
                <h2>Halo, <?= htmlspecialchars($currentName) ?></h2>
            </div>
            <div class="top-actions">
                <?php if ($currentRole === 'support'): ?>
                    <button class="pill neutral" onclick="openUserModal()">+ User Baru</button>
                <?php endif; ?>
                <span class="pill duty-pill" id="support-duty-pill">
                    <span class="status-dot offline"></span>
                    Support duty: -
                </span>
                <a href="auth/logout.php" class="pill ghost">Logout</a>
            </div>
        </header>

        <div class="main-grid">
            <aside class="ticket-panel">
                <div class="panel-header">
                    <div>
                        <p class="eyebrow"></p>
                        <h3>Buat Ticket</h3>
                    </div>
                    <span class="pill neutral">Complain Online</span>
                </div>
                <form id="ticket-form" class="ticket-form">
                    <input type="text" name="title" id="ticket-title" placeholder="Judul ticket (contoh: Web so, Web LIS)" required>
                    <textarea name="description" id="ticket-desc" rows="3" placeholder="Ceritakan detail kendala..." required></textarea>
                    <div class="attachment-field">
                        <label class="attachment-label" for="ticket-attachment">Lampirkan dokumen pendukung</label>
                        <div class="attachment-input-row">
                            <label for="ticket-attachment" class="btn-attach">Pilih File</label>
                            <div id="ticket-attachment-name" class="file-preview" style="display:none;"></div>
                        </div>
                        <input type="file" id="ticket-attachment" name="attachments[]" multiple style="display:none;">
                        <p class="muted small">Format diizinkan: gambar, PDF, DOC/DOCX, ZIP. Bisa lebih dari satu.</p>
                    </div>
                    <button type="submit" class="btn-primary">Buat Ticket</button>
                </form>

                <div class="ticket-list-header">
                    <h4>Daftar Ticket</h4>
                    <div class="ticket-list-controls">
                        <input type="text" id="ticket-search" class="ticket-search-input" placeholder="Cari ticket (ID / judul)" autocomplete="off">
                        <button class="pill ghost" id="filter-toggle" data-filter="all">Semua</button>
                    </div>
                </div>
                <div class="ticket-list" id="ticket-list">
                    <div class="empty">Memuat ticket...</div>
                </div>
            </aside>

            <section class="chat-panel">
                <div class="chat-header" id="chat-meta">
                    <div>
                        <p class="eyebrow">Ticket belum dipilih</p>
                        <h3>Pilih atau buat ticket untuk mulai chat</h3>
                    </div>
                </div>

                <div id="chat-box" class="chat-box">
                    <div class="empty">Belum ada ticket yang dipilih.</div>
                </div>

                <div class="chat-input-area">
                    <div id="file-preview-name" class="file-preview" style="display:none;"></div>
                    <form id="chat-form" class="chat-form">
                        <label for="file-input" class="btn-attach" title="Lampirkan file">Attach</label>
                        <input type="file" id="file-input" name="file" style="display:none;">
                        <input type="text" id="message-input" name="message" placeholder="Ketik pesan untuk ticket ini..." autocomplete="off">
                        <button type="submit" class="btn-send">Kirim</button>
                    </form>
                    <p class="muted small" id="chat-hint">Pilih ticket untuk mengirim pesan.</p>
                </div>
                <audio id="notif-sound" src="assets/notification.mp3"></audio>
            </section>
        </div>
    </div>

    <script>
        const chatBox = document.getElementById('chat-box');
        const chatForm = document.getElementById('chat-form');
        const fileInput = document.getElementById('file-input');
        const msgInput = document.getElementById('message-input');
        const filePreview = document.getElementById('file-preview-name');
        const notifSound = document.getElementById('notif-sound');
        const chatMeta = document.getElementById('chat-meta');
        const chatHint = document.getElementById('chat-hint');
        const ticketListEl = document.getElementById('ticket-list');
        const ticketForm = document.getElementById('ticket-form');
        const filterToggle = document.getElementById('filter-toggle');
        const supportDutyPill = document.getElementById('support-duty-pill');
        const currentUserId = <?= $_SESSION['user']['id'] ?>;
        const ticketFileInput = document.getElementById('ticket-attachment');
        const ticketFileName = document.getElementById('ticket-attachment-name');
        const ticketSearch = document.getElementById('ticket-search');

        let activeTicket = null;
        let lastMsgId = 0;
        let chatInterval = null;
        let currentFilter = 'all';
        let ticketCache = [];
        let supportInterval = null;
        let inactivityTimer = null;
        const INACTIVITY_LIMIT = 120000; // 2 menit tanpa klik/ketik => refresh

        function setChatDisabled(disabled, message = '') {
            msgInput.disabled = disabled;
            msgInput.placeholder = disabled ? message : 'Ketik pesan untuk ticket ini...';
            chatForm.querySelector('.btn-send').disabled = disabled;
            chatForm.querySelector('.btn-attach').classList.toggle('disabled', disabled);
            chatHint.textContent = message || ' ';
        }

        // Preview nama file saat dipilih
        fileInput.addEventListener('change', function () {
            if (this.files.length > 0) {
                filePreview.style.display = 'block';
                filePreview.innerText = "File terpilih: " + this.files[0].name;
            } else {
                filePreview.style.display = 'none';
            }
        });

        function renderChatMeta() {
            if (!activeTicket) {
                chatMeta.innerHTML = `
                    <div>
                        <p class="eyebrow">Ticket belum dipilih</p>
                        <h3>Pilih atau buat ticket untuk mulai chat</h3>
                    </div>`;
                return;
            }
            const statusPill = `<span class="pill ${activeTicket.status === 'closed' ? 'danger' : 'success'}">${activeTicket.status}</span>`;
            const closeBtn = activeTicket.status === 'open'
                ? `<button class="pill warning" id="close-ticket-btn">Tutup Ticket</button>`
                : '';
            const attachmentBlock = (activeTicket.attachments && activeTicket.attachments.length)
                ? `<div class="attachment-inline">${activeTicket.attachments.map(a => `<a href="${a.path}" target="_blank" class="file-link">📎 ${a.name || 'Lampiran'}</a>`).join('')}</div>`
                : `<span class="muted small">Tidak ada lampiran ticket.</span>`;
            const createdInfo = activeTicket.created_at ? `<div class="meta-line">Dibuat: ${activeTicket.created_at}</div>` : '';
            const closedInfo = activeTicket.closed_at ? `<div class="meta-line">Ditutup: ${activeTicket.closed_at}</div>` : '';
            const creatorInfo = activeTicket.creator ? `<div class="meta-line">Oleh: ${activeTicket.creator}</div>` : '';
            const departmentInfo = activeTicket.department ? `<div class="meta-line">Bagian: ${activeTicket.department}</div>` : '';
            chatMeta.innerHTML = `
                <div>
                    <p class="eyebrow">${activeTicket.ticket_id || activeTicket.code || ''}</p>
                    <h3>${activeTicket.title}</h3>
                    <p class="muted">${activeTicket.description || 'Tanpa deskripsi'}</p>
                    <div class="meta-line-wrap">
                        ${creatorInfo}
                        ${departmentInfo}
                        ${createdInfo}
                        ${closedInfo}
                    </div>
                    <div class="attachment-row">${attachmentBlock}</div>
                    ${activeTicket.status === 'open' ? `
                        <div class="append-row">
                            <input type="file" id="append-attachment" name="append_attachments[]" multiple style="display:none;">
                            <label for="append-attachment" class="btn-attach small-btn">Pilih File</label>
                            <button class="pill neutral small-pill" id="append-attachment-btn" type="button">Upload</button>
                            <div id="append-attachment-name" class="file-preview inline" style="display:none;"></div>
                        </div>
                    ` : ''}
                </div>
                <div class="meta-actions">
                    
                    ${closeBtn}
                </div>
            `;
            const closeButton = document.getElementById('close-ticket-btn');
            if (closeButton) {
                closeButton.addEventListener('click', closeTicket);
            }
            const appendInput = document.getElementById('append-attachment');
            const appendName = document.getElementById('append-attachment-name');
            const appendBtn = document.getElementById('append-attachment-btn');
            if (appendInput) {
                appendInput.addEventListener('change', () => {
                    if (appendInput.files.length > 0) {
                        appendName.style.display = 'block';
                        appendName.innerHTML = Array.from(appendInput.files).map(f => `<div>${f.name}</div>`).join('');
                    } else {
                        appendName.style.display = 'none';
                        appendName.innerHTML = '';
                    }
                });
            }
            if (appendBtn && appendInput) {
                appendBtn.addEventListener('click', () => {
                    if (!appendInput.files.length) {
                        alert('Pilih file terlebih dahulu');
                        return;
                    }
                    const fd = new FormData();
                    fd.append('action', 'append_attachment');
                    fd.append('ticket_id', activeTicket.ticket_id || activeTicket.id);
                    Array.from(appendInput.files).forEach(f => fd.append('attachments[]', f));
                    fetch('tickets.php', { method: 'POST', body: fd })
                        .then(res => res.json())
                        .then(resp => {
                            if (resp.status === 'success') {
                                loadTickets();
                                appendInput.value = '';
                                appendName.style.display = 'none';
                                appendName.innerHTML = '';
                                alert('Lampiran ditambahkan.');
                            } else {
                                alert(resp.message || 'Gagal menambahkan lampiran');
                            }
                        })
                        .catch(() => alert('Gagal menambahkan lampiran'));
                });
            }
        }

        function renderTickets(tickets) {
            ticketListEl.innerHTML = '';
            if (!tickets.length) {
                ticketListEl.innerHTML = '<div class="empty">Belum ada ticket.</div>';
                return;
            }
            let added = 0;
            const term = (ticketSearch.value || '').toLowerCase();
            tickets.forEach(t => {
                if (currentFilter !== 'all' && t.status !== currentFilter) return;
                if (term) {
                    const hay = [
                        t.ticket_id || '',
                        t.code || '',
                        t.title || '',
                        t.description || '',
                        t.department || '',
                        t.creator || '',
                        t.created_by || ''
                    ].join(' ').toLowerCase();
                    if (!hay.includes(term)) return;
                }
                const item = document.createElement('button');
                item.className = 'ticket-item ' + (activeTicket && activeTicket.id == t.id ? 'active' : '');
                item.innerHTML = `
                    <div>
                        <div class="ticket-code">${t.ticket_id || t.code}</div>
                        <div class="ticket-title">${t.title}</div>
                        <div class="ticket-desc">${(t.description || '').slice(0, 70)}</div>
                        <div class="ticket-meta-line">By: ${t.creator || '-'}</div>
                        <div class="ticket-meta-line">Bagian: ${t.department || '-'}</div>
                        <div class="ticket-meta-line">Dibuat: ${t.created_at || '-'}</div>
                        ${t.closed_at ? `<div class="ticket-meta-line">Ditutup: ${t.closed_at}</div>` : ''}
                        ${(t.attachments && t.attachments.length) ? `
                            <div class="ticket-attachments-preview">
                                ${t.attachments.map(a => `<span class="ticket-attachment-tag" title="${a.name}">${a.name}</span>`).join('')}
                            </div>
                        ` : ''}
                    </div>
                    <span class="pill ${t.status === 'closed' ? 'danger' : 'success'}">${t.status}</span>
                `;
                item.addEventListener('click', () => selectTicket(t));
                ticketListEl.appendChild(item);
                added++;
            });
            if (added === 0) {
                ticketListEl.innerHTML = '<div class="empty">Tidak ada ticket untuk filter ini.</div>';
            }
        }

        function loadTickets() {
            fetch('tickets.php')
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        ticketCache = data.data;
                        renderTickets(ticketCache);
                        // Update active ticket object reference
                        if (activeTicket) {
                            const updated = ticketCache.find(t => t.id == activeTicket.id);
                            if (updated) {
                                activeTicket = updated;
                                renderChatMeta();
                                setChatDisabled(updated.status === 'closed', updated.status === 'closed' ? 'Ticket sudah ditutup.' : '');
                            }
                        }
                    } else {
                        ticketListEl.innerHTML = `<div class="empty">${data.message || 'Gagal memuat ticket'}</div>`;
                    }
                })
                .catch(() => ticketListEl.innerHTML = '<div class="empty">Gagal memuat ticket.</div>');
        }

        function selectTicket(ticket) {
            activeTicket = ticket;
            lastMsgId = 0;
            renderTickets(ticketCache);
            renderChatMeta();
            setChatDisabled(ticket.status === 'closed', ticket.status === 'closed' ? 'Ticket sudah ditutup.' : '');
            loadMessages();
            if (chatInterval) clearInterval(chatInterval);
            chatInterval = setInterval(loadMessages, 2000);
        }

        function loadMessages() {
            if (!activeTicket) {
                chatBox.innerHTML = '<div class="empty">Belum ada ticket yang dipilih.</div>';
                setChatDisabled(true, 'Pilih ticket untuk mulai chat.');
                return;
            }
            fetch('chat.php?ticket_id=' + encodeURIComponent(activeTicket.ticket_id || activeTicket.id))
                .then(res => res.json())
                .then(resp => {
                    if (resp.status !== 'success') {
                        chatBox.innerHTML = `<div class="empty">${resp.message || 'Gagal memuat pesan'}</div>`;
                        return;
                    }
                    const data = resp.data;
                    if (data.length > 0) {
                        const lastMsg = data[data.length - 1];
                        const msgId = parseInt(lastMsg.id);
                        if (lastMsgId !== 0 && msgId > lastMsgId && lastMsg.user_id != currentUserId) {
                            notifSound.play().catch(() => { });
                        }
                        lastMsgId = msgId;
                    }
                    chatBox.innerHTML = '';
                    if (!data.length) {
                        chatBox.innerHTML = '<div class="empty">Belum ada chat pada ticket ini.</div>';
                    }
                    data.forEach(msg => {
                        const isSelf = msg.user_id == currentUserId;
                        const div = document.createElement('div');
                        div.className = 'message ' + (isSelf ? 'self' : 'other');

                        let content = '';
                        if (!isSelf) content += `<div class="username">${msg.username}</div>`;

                        if (msg.file) {
                            let fileName = msg.file.split('/').pop();
                            if (fileName.includes('_')) {
                                fileName = fileName.substring(fileName.indexOf('_') + 1);
                            }
                            const ext = fileName.split('.').pop().toLowerCase();
                            if (['jpg', 'jpeg', 'png', 'gif'].includes(ext)) {
                                content += `<img src="${msg.file}" class="chat-img" alt="${fileName}" onclick="openImageModal('${msg.file}', '${fileName}')">`;
                            } else {
                                content += `<a href="${msg.file}" target="_blank" class="file-link">Lampiran: ${fileName}</a>`;
                            }
                        }

                        if (msg.message) content += `<div class="text">${msg.message}</div>`;
                        content += `<div class="time">${msg.time}</div>`;

                        div.innerHTML = content;
                        chatBox.appendChild(div);
                    });
                    chatBox.scrollTop = chatBox.scrollHeight;
                })
                .catch(() => {
                    chatBox.innerHTML = '<div class="empty">Gagal memuat pesan.</div>';
                });
        }

        chatForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!activeTicket) {
                alert('Pilih ticket terlebih dahulu.');
                return;
            }
            if (activeTicket.status === 'closed') {
                alert('Ticket sudah ditutup.');
                return;
            }

            const formData = new FormData(this);
            formData.append('ticket_id', activeTicket.ticket_id || activeTicket.id);

            if (!msgInput.value.trim() && fileInput.files.length === 0) return;

            fetch('chat.php', {
                method: 'POST',
                body: formData
            })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        msgInput.value = '';
                        fileInput.value = '';
                        filePreview.style.display = 'none';
                        loadMessages();
                        setTimeout(() => chatBox.scrollTop = chatBox.scrollHeight, 100);
                    } else if (data.status === 'empty') {
                        // ignore
                    } else {
                        alert("Gagal mengirim: " + (data.message || "Kesalahan tidak diketahui"));
                    }
                })
                .catch(err => {
                    alert("Gagal: " + err.message);
                });
        });

        ticketForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData(this);
            fetch('tickets.php', {
                method: 'POST',
                body: fd
            })
                .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    this.reset();
                    ticketFileName.style.display = 'none';
                    ticketFileName.innerHTML = '';
                    currentFilter = 'all';
                    filterToggle.textContent = 'Semua';
                    activeTicket = data.data;
                    ticketCache = [data.data, ...ticketCache];
                    selectTicket(activeTicket);
                        loadTickets();
                } else {
                    alert(data.message || 'Gagal membuat ticket');
                }
                })
                .catch(() => alert('Gagal membuat ticket.'));
        });

        ticketFileInput.addEventListener('change', () => {
            if (ticketFileInput.files.length > 0) {
                ticketFileName.style.display = 'block';
                ticketFileName.innerHTML = Array.from(ticketFileInput.files).map(f => `<div>${f.name}</div>`).join('');
            } else {
                ticketFileName.style.display = 'none';
                ticketFileName.innerHTML = '';
            }
        });

        ticketSearch.addEventListener('input', () => renderTickets(ticketCache));

        filterToggle.addEventListener('click', () => {
            if (currentFilter === 'all') {
                currentFilter = 'open';
                filterToggle.textContent = 'Open';
            } else if (currentFilter === 'open') {
                currentFilter = 'closed';
                filterToggle.textContent = 'Closed';
            } else {
                currentFilter = 'all';
                filterToggle.textContent = 'Semua';
            }
            loadTickets();
        });

        function closeTicket() {
            if (!activeTicket) return;
            if (!confirm('Yakin ingin menutup ticket ini?')) return;
            const fd = new FormData();
            fd.append('action', 'close');
            fd.append('ticket_id', activeTicket.id);
            fetch('tickets.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        activeTicket.status = 'closed';
                        renderChatMeta();
                        setChatDisabled(true, 'Ticket sudah ditutup.');
                        loadTickets();
                    } else {
                        alert(data.message || 'Gagal menutup ticket');
                    }
                })
                .catch(() => alert('Gagal menutup ticket.'));
        }

        // Init
        setChatDisabled(true, 'Pilih ticket untuk mulai chat.');
        loadTickets();
        fetchSupportDuty();
        supportInterval = setInterval(fetchSupportDuty, 5000);
        startInactivityWatch();

        // Image modal for chat thumbnails
        const modalHtml = `
            <div id="img-modal" class="img-modal" style="display:none;">
                <div class="img-modal-backdrop"></div>
                <div class="img-modal-content">
                    <button id="img-modal-close" class="pill ghost small-pill">Tutup</button>
                    <img id="img-modal-img" src="" alt="">
                    <div id="img-modal-name" class="muted small"></div>
                </div>
            </div>`;
        document.body.insertAdjacentHTML('beforeend', modalHtml);

        // User Modal (Only for support)
        const userModalHtml = `
            <div id="user-modal" class="img-modal" style="display:none;">
                <div class="img-modal-backdrop" onclick="closeUserModal()"></div>
                <div class="img-modal-content" style="background:white; padding:20px; border-radius:8px; width:100%; max-width:400px; text-align:left;">
                    <h3 style="margin-top:0;">Tambah User Baru</h3>
                    <form id="user-form" style="display:flex; flex-direction:column; gap:10px; margin-top:15px;">
                        <input type="text" name="username" placeholder="Username" required style="padding:10px; border:1px solid #ddd; border-radius:4px;">
                        <input type="password" name="password" placeholder="Password" required style="padding:10px; border:1px solid #ddd; border-radius:4px;">
                        <select name="role" style="padding:10px; border:1px solid #ddd; border-radius:4px;">
                            <option value="user">User</option>
                            <option value="support">Support</option>
                        </select>
                        <input type="text" name="department" placeholder="Bagian / Departemen" style="padding:10px; border:1px solid #ddd; border-radius:4px;">
                        <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:10px;">
                            <button type="button" class="pill ghost" onclick="closeUserModal()">Batal</button>
                            <button type="submit" class="btn-primary">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>`;
        <?php if ($currentRole === 'support'): ?>
            document.body.insertAdjacentHTML('beforeend', userModalHtml);
        <?php endif; ?>

        const imgModal = document.getElementById('img-modal');
        const imgModalImg = document.getElementById('img-modal-img');
        const imgModalName = document.getElementById('img-modal-name');
        const imgModalClose = document.getElementById('img-modal-close');
        const imgModalBackdrop = document.querySelector('.img-modal-backdrop');

        window.openImageModal = (src, name) => {
            imgModalImg.src = src;
            imgModalName.textContent = name || '';
            imgModal.style.display = 'flex';
        };
        function closeImgModal() {
            imgModal.style.display = 'none';
            imgModalImg.src = '';
            imgModalName.textContent = '';
        }
        imgModalClose.addEventListener('click', closeImgModal);
        imgModalBackdrop.addEventListener('click', closeImgModal);

        // User Modal Functions
        window.openUserModal = () => {
            document.getElementById('user-modal').style.display = 'flex';
        };
        window.closeUserModal = () => {
            document.getElementById('user-modal').style.display = 'none';
            document.getElementById('user-form').reset();
        };
        const userForm = document.getElementById('user-form');
        if (userForm) {
            userForm.addEventListener('submit', function(e){
                e.preventDefault();
                const fd = new FormData(this);
                fetch('users.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if(data.status === 'success') {
                        alert('User berhasil dibuat');
                        closeUserModal();
                    } else {
                        alert(data.message);
                    }
                })
                .catch(err => alert('Gagal request'));
            });
        }

        function fetchSupportDuty() {
            fetch('support_status.php', { method: 'POST' })
                .then(res => res.json())
                .then(resp => {
                    if (resp.status !== 'success') return;
                    const list = resp.data || [];
                    const onlineNames = list.filter(i => i.online).map(i => i.username);
                    const names = onlineNames.length ? onlineNames.join(', ') : 'Tidak ada support online';
                    const hasOnline = onlineNames.length > 0;
                    supportDutyPill.innerHTML = `<span class="status-dot ${hasOnline ? 'online' : 'offline'}"></span> ${hasOnline ? names + ' duty' : names}`;
                    supportDutyPill.classList.toggle('active', hasOnline);
                })
                .catch(() => { });
        }

        function resetInactivityTimer() {
            if (inactivityTimer) clearTimeout(inactivityTimer);
            inactivityTimer = setTimeout(() => {
                location.reload();
            }, INACTIVITY_LIMIT);
        }

        function startInactivityWatch() {
            document.addEventListener('click', resetInactivityTimer);
            document.addEventListener('keydown', resetInactivityTimer);
            resetInactivityTimer();
        }
    </script>
</body>

</html>
