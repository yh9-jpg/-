// Set current year in footer
document.addEventListener("DOMContentLoaded", () => {
    const yearSpan = document.getElementById("year");
    if (yearSpan) {
        yearSpan.textContent = new Date().getFullYear();
    }

    // Floating donate button scroll
    const floatingBtn = document.getElementById("floating-donate-btn");
    if (floatingBtn) {
        floatingBtn.addEventListener("click", () => {
            const donateSection = document.getElementById("donate");
            if (donateSection) {
                donateSection.scrollIntoView({ behavior: "smooth" });
            }
        });
    }

    // Copy wallet address
    const copyBtn = document.getElementById("copy-wallet-btn");
    if (copyBtn) {
        copyBtn.addEventListener("click", () => {
            const addrEl = document.getElementById("wallet-address");
            if (!addrEl) return;
            const text = addrEl.textContent.trim();
            navigator.clipboard.writeText(text)
                .then(() => {
                    const original = copyBtn.textContent;
                    copyBtn.textContent = "Copied ✓";
                    setTimeout(() => copyBtn.textContent = original, 1500);
                })
                .catch(() => {
                    alert("Unable to copy. Please copy manually.");
                });
        });
    }

    // Load admin status then data
    Promise.all([
        fetch("admin.php?status=1", { credentials: "same-origin" }).then(r => r.ok ? r.json() : { logged_in: false, csrf: null }).catch(() => ({ logged_in: false, csrf: null })),
        fetch("data.json?" + Date.now()).then(res => res.json()).catch(() => null)
    ]).then(([adminStatus, data]) => {
        populateFromData(data || {});
        if (adminStatus && adminStatus.logged_in) {
            enableInlineVideoAdmin(adminStatus.csrf, data || { videos: [] });
        }
        initMotionGallery();
    }).catch(err => {
        console.warn("Init error", err);
        initMotionGallery();
    });
});

function populateFromData(data) {
    if (!data) return;

    // Wallet
    if (data.wallet && data.wallet.address) {
        const addr = document.getElementById("wallet-address");
        if (addr) addr.textContent = data.wallet.address;
    }

    // Contact email
    if (data.contact && data.contact.email) {
        const ce = document.getElementById("contact-email");
        if (ce) ce.textContent = data.contact.email;
    }

    // Videos
    if (Array.isArray(data.videos)) {
        const grid = document.getElementById("videos-grid");
        if (grid) {
            grid.innerHTML = "";
            // فقط اعرض الفيديوهات الكاملة (بها عنوان على الأقل ورابط صحيح)
            const validVideos = data.videos.filter(v => {
                const hasTitle = (v.title_en && v.title_en.trim()) || (v.title_ar && v.title_ar.trim());
                const url = v.url || v.embed_url || "";
                const hasValidUrl = url && url.trim();
                return hasTitle && hasValidUrl;
            });
            
            validVideos.forEach((v, i) => {
                const url = v.url || v.embed_url || "";
                const kind = v.kind ? v.kind : ((url && url.startsWith("assets/videos/")) ? "file" : "embed");
                const card = document.createElement("div");
                card.className = "video-card";
                card.dataset.index = String(i);
                card.innerHTML = `
                    <div class="video-thumb" data-video-kind="${kind}">
                        ${kind === "file" ? `<video src="${url}" preload="metadata"></video>` : `<iframe src="${url}" loading="lazy" allowfullscreen></iframe>`}
                        <button class="video-expand-btn" onclick="expandVideo(${i})" title="Expand Video - توسيع الفيديو">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                                <path d="M7 14H5v5h5v-2H7v-3zm-2-4h2V7h3V5H5v5zm12 7h-3v2h5v-5h-2v3zM14 5v2h3v3h2V5h-5z"/>
                            </svg>
                        </button>
                        ${kind === "file" ? `
                        <button class="video-fullscreen-btn" onclick="fullscreenLocalVideo(this)" title="Fullscreen - ملء الشاشة">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                                <path d="M7 14H5v5h5v-2H7v-3zm-2-4h2V7h3V5H5v5zm12 7h-3v2h5v-5h-2v3zM14 5v2h3v3h2V5h-5z"/>
                            </svg>
                        </button>
                        ` : ""}
                    </div>
                    <div class="video-info">
                        <div class="video-title">${v.title_en || ""}</div>
                        <div class="video-caption">${v.title_ar || ""}</div>
                    </div>
                `;
                grid.appendChild(card);
            });
            
            // Create modal if doesn't exist
            if (!document.getElementById("video-modal")) {
                const modal = document.createElement("div");
                modal.id = "video-modal";
                modal.className = "video-modal";
                modal.innerHTML = `
                    <div class="video-modal-content">
                        <button class="video-modal-close" onclick="closeVideoModal()">×</button>
                        <div id="modal-video-container"></div>
                    </div>
                `;
                document.body.appendChild(modal);
                
                // Close on background click
                modal.addEventListener("click", (e) => {
                    if (e.target === modal) closeVideoModal();
                });
            }
        }
    }

    // Updates
    if (Array.isArray(data.updates)) {
        const ug = document.getElementById("updates-grid");
        if (ug) {
            ug.innerHTML = "";
            data.updates.forEach(u => {
                const card = document.createElement("div");
                card.className = "update-card";
                card.innerHTML = `
                    <div class="update-title">${u.title_en || ""}</div>
                    <div class="update-date">${u.date || ""}</div>
                    <div class="update-text">${u.text_en || ""}</div>
                    <div class="update-text">${u.text_ar || ""}</div>
                `;
                ug.appendChild(card);
            });
        }
    }
}

// Expand video in modal
function expandVideo(index) {
    fetch("data.json?" + Date.now())
        .then(res => res.json())
        .then(data => {
            if (!data.videos || !data.videos[index]) return;
            
            const video = data.videos[index];
            const url = video.url || video.embed_url || "";
            const kind = video.kind ? video.kind : ((url && url.startsWith("assets/videos/")) ? "file" : "embed");
            
            const modal = document.getElementById("video-modal");
            const container = document.getElementById("modal-video-container");
            
            if (modal && container) {
                if (kind === "file") {
                    const videoEl = document.createElement("video");
                    videoEl.src = url;
                    videoEl.controls = true;
                    videoEl.autoplay = true;
                    videoEl.style.cssText = "width: 100%; height: 100%; object-fit: contain;";
                    container.innerHTML = "";
                    container.appendChild(videoEl);
                } else {
                    container.innerHTML = `<iframe src="${url}" style="width: 100%; height: 70vh; border: 0;" allowfullscreen></iframe>`;
                }
                modal.classList.add("active");
                document.body.style.overflow = "hidden";
            }
        })
        .catch(err => console.error("Error loading video:", err));
}

// Fullscreen for local video
function fullscreenLocalVideo(btn) {
    // العثور على عنصر الفيديو الأقرب
    const videoElement = btn.closest(".video-thumb").querySelector("video");
    if (!videoElement) return;
    
    if (videoElement.requestFullscreen) {
        videoElement.requestFullscreen().catch(err => console.warn("Fullscreen error:", err));
    } else if (videoElement.webkitRequestFullscreen) {
        videoElement.webkitRequestFullscreen();
    } else if (videoElement.msRequestFullscreen) {
        videoElement.msRequestFullscreen();
    }
}

// Close video modal
function closeVideoModal() {
    const modal = document.getElementById("video-modal");
    const container = document.getElementById("modal-video-container");
    
    if (modal) {
        modal.classList.remove("active");
        document.body.style.overflow = "";
    }
    
    if (container) {
        container.innerHTML = "";
    }
}

// Inline admin controls for videos on homepage
function enableInlineVideoAdmin(csrf, data) {
    const grid = document.getElementById("videos-grid");
    if (!grid) return;

    // Add admin toolbar to each video card
    Array.from(grid.querySelectorAll('.video-card')).forEach(card => {
        const i = card.dataset.index ? parseInt(card.dataset.index, 10) : -1;
        if (i < 0) return;
        const form = document.createElement('form');
        form.method = 'post';
        form.action = 'admin.php';
        form.style.margin = '0.4rem 0 0.6rem';
        form.innerHTML = `
            <input type="hidden" name="csrf_token" value="${csrf}">
            <button type="submit" name="delete_video_index" value="${i}" class="admin-mini-btn">حذف الفيديو • Delete</button>
        `;
        card.appendChild(form);
    });

    // Add "Add New Video" compact form at end
    const addWrap = document.createElement('div');
    addWrap.className = 'video-card';
    addWrap.style.padding = '0.8rem';
    addWrap.innerHTML = `
        <div class="video-info">
            <div class="video-title">+ إضافة فيديو جديد</div>
            <form method="post" action="admin.php" enctype="multipart/form-data" class="admin-add-form">
                <input type="hidden" name="csrf_token" value="${csrf}">
                <label style="display:block;font-size:0.82rem;margin-top:0.3rem;">Title EN</label>
                <input type="text" name="videos_new[title_en]" class="admin-input" placeholder="Food parcels distribution...">
                <label style="display:block;font-size:0.82rem;margin-top:0.3rem;">Title AR</label>
                <input type="text" name="videos_new[title_ar]" class="admin-input" placeholder="توزيع سلال غذائية...">
                <label style="display:block;font-size:0.82rem;margin-top:0.3rem;">Embed URL (YouTube)</label>
                <input type="text" name="videos_new[embed_url]" class="admin-input" placeholder="https://www.youtube.com/embed/...">
                <label style="display:block;font-size:0.82rem;margin-top:0.3rem;">Upload Video</label>
                <input type="file" name="videos_new_file" class="admin-input" accept="video/*">
                <div style="margin-top:0.5rem;">
                    <button type="submit" class="admin-mini-btn">حفظ الفيديو الجديد • Save</button>
                </div>
            </form>
        </div>`;
    grid.appendChild(addWrap);
}

// Tilt + reveal interactions for motion gallery
function initMotionGallery() {
    const cards = document.querySelectorAll(".motion-card");
    if (!cards.length) return;

    const allowTilt = window.matchMedia("(pointer: fine)").matches;
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add("is-visible");
            }
        });
    }, { threshold: 0.35 });

    cards.forEach((card, idx) => {
        observer.observe(card);
        card.style.setProperty("--motion-delay", `${idx * 0.12}s`);

        if (!allowTilt) return;

        const img = card.querySelector(".motion-media img");
        const tilt = Number(card.dataset.tilt || 8);
        const depth = Number(card.dataset.depth || 12);

        const reset = () => {
            card.style.transform = "";
            if (img) img.style.transform = "";
        };

        card.addEventListener("mousemove", (e) => {
            const rect = card.getBoundingClientRect();
            const x = (e.clientX - rect.left) / rect.width - 0.5;
            const y = (e.clientY - rect.top) / rect.height - 0.5;
            const rotateX = (-y * tilt).toFixed(2);
            const rotateY = (x * tilt).toFixed(2);

            card.style.transform = `perspective(900px) rotateX(${rotateX}deg) rotateY(${rotateY}deg) translate3d(${(x * depth).toFixed(2)}px, ${(y * depth).toFixed(2)}px, 0)`;

            if (img) {
                img.style.transform = `scale(1.06) translate3d(${(x * 14).toFixed(2)}px, ${(y * 12).toFixed(2)}px, 0)`;
            }
        });

        card.addEventListener("mouseleave", reset);
    });
}