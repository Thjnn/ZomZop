// Trợ lý ZomZop (góc dưới phải). Máy chủ trả: reply, items (thẻ món), suggestions (câu hỏi nhanh), link_url/link_label.
// Chèn chữ bằng textContent, không bao giờ innerHTML với tin của khách / máy chủ.
// Đường dẫn API lấy từ data-* của khung chat (route() của Laravel) nên vẫn đúng khi web đặt trong thư mục con.
const toggle = document.getElementById("chatbot-toggle");
const panel = document.getElementById("chatbot-panel");

if (toggle && panel) {
    const list = document.getElementById("chatbot-messages");
    const chips = document.getElementById("chatbot-suggestions");
    const form = document.getElementById("chatbot-form");
    const input = form.querySelector('input[name="message"]');
    const sendBtn = form.querySelector("button");
    const urls = {
        messages: panel.dataset.messagesUrl,
        send: panel.dataset.sendUrl,
        reset: panel.dataset.resetUrl,
    };
    const WELCOME = {
        role: "bot",
        content:
            "Xin chào! Mình là trợ lý ZomZop. Mình có thể gợi ý món theo khẩu vị, số người, ngân sách; báo giá món, mã giảm giá, phí giao hàng hoặc kiểm tra đơn của bạn.",
        suggestions: ["Gợi ý món cho 2 người dưới 150k", "Món nào bán chạy?", "Có mã giảm giá không?", "Phí giao hàng bao nhiêu?"],
    };
    let loaded = false;
    let busy = false;

    class ChatError extends Error {}

    /** Gọi API, đổi mọi kiểu lỗi thành câu tiếng Việt dễ hiểu */
    async function call(url, options = {}) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 40000);
        let res;
        try {
            res = await fetch(url, {
                credentials: "same-origin",
                redirect: "manual", // trang lỗi của hosting hay chuyển hướng sang tên miền khác: tự xử lý thay vì để trình duyệt chặn
                signal: controller.signal,
                ...options,
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                    ...(options.headers || {}),
                },
            });
        } catch (err) {
            console.warn("[chatbot]", err);
            throw new ChatError(
                err.name === "AbortError"
                    ? "Trợ lý phản hồi quá lâu, bạn thử lại nhé."
                    : "Mất kết nối mạng, bạn kiểm tra Internet rồi thử lại nhé."
            );
        } finally {
            clearTimeout(timer);
        }

        if (res.type === "opaqueredirect" || res.status === 0) {
            throw new ChatError("Máy chủ đang chuyển hướng yêu cầu (thường do phiên hết hạn hoặc máy chủ lỗi). Bạn tải lại trang rồi thử lại nhé.");
        }
        if (res.status === 419) throw new ChatError("Phiên làm việc đã hết hạn, bạn tải lại trang (F5) rồi gửi lại nhé.");
        if (res.status === 429) throw new ChatError("Bạn gửi hơi nhanh, đợi khoảng một phút rồi hỏi tiếp nhé.");

        const isJson = (res.headers.get("content-type") || "").includes("application/json");
        if (res.status === 422 && isJson) {
            const data = await res.json();
            throw new ChatError(Object.values(data.errors || {})[0]?.[0] || "Tin nhắn chưa hợp lệ.");
        }
        if (!res.ok) {
            console.warn("[chatbot] HTTP", res.status, url);
            throw new ChatError(`Máy chủ đang gặp sự cố (mã ${res.status}), bạn thử lại sau nhé.`);
        }
        if (!isJson) {
            console.warn("[chatbot] Không phải JSON", res.headers.get("content-type"), url);
            throw new ChatError("Máy chủ trả về dữ liệu không đúng định dạng. Bạn tải lại trang rồi thử lại nhé.");
        }
        return res.json();
    }

    /** Chỉ nhận đường dẫn trong chính web này */
    const safeUrl = (url) => {
        if (!url) return null;
        try {
            const u = new URL(url, window.location.href);
            return u.origin === window.location.origin ? u.href : null;
        } catch {
            return null;
        }
    };

    const scrollDown = () => (list.scrollTop = list.scrollHeight);

    const card = (item) => {
        const box = document.createElement("div");
        box.className = "flex items-center gap-2 bg-slate-50 border border-slate-100 rounded-xl p-2";
        box.dataset.itemId = item.id;

        const img = document.createElement("img");
        img.src = item.image;
        img.alt = "";
        img.loading = "lazy";
        img.className = "w-12 h-12 rounded-lg object-cover shrink-0 bg-white";

        const info = document.createElement("div");
        info.className = "min-w-0 flex-1";
        const name = document.createElement("p");
        name.className = "font-semibold text-slate-800 text-xs leading-snug line-clamp-2";
        name.textContent = item.name;
        const price = document.createElement("p");
        price.className = "text-xs text-red-500 font-semibold";
        price.textContent = item.price;
        if (item.old_price) {
            const old = document.createElement("span");
            old.className = "ml-1 text-slate-400 line-through font-normal";
            old.textContent = item.old_price;
            price.append(old);
        }
        info.append(name, price);

        // Dùng lại nút "thêm vào giỏ" của trang (item-modal.js): món có topping sẽ mở khung chọn topping
        const add = document.createElement("button");
        add.type = "button";
        add.className = "btn-add-cart shrink-0 px-2.5 py-1.5 rounded-full bg-red-500 hover:bg-red-600 text-white text-xs font-semibold cursor-pointer";
        add.dataset.id = item.id;
        if (item.has_toppings) add.dataset.hasToppings = "1";
        add.textContent = "+ Giỏ";
        add.setAttribute("aria-label", `Thêm ${item.name} vào giỏ`);

        box.append(img, info, add);
        return box;
    };

    const add = (m) => {
        const row = document.createElement("div");
        row.className = m.role === "user" ? "flex justify-end" : "flex justify-start";
        const bubble = document.createElement("div");
        bubble.className =
            "max-w-[85%] px-3 py-2 rounded-2xl whitespace-pre-line break-words " +
            (m.role === "user" ? "bg-red-500 text-white rounded-br-sm" : "bg-white text-slate-800 shadow-sm rounded-bl-sm");
        bubble.textContent = m.content;

        if (m.role !== "user" && Array.isArray(m.items) && m.items.length) {
            const cards = document.createElement("div");
            cards.className = "mt-2 space-y-1.5 whitespace-normal";
            m.items.forEach((item) => cards.append(card(item)));
            bubble.append(cards);
        }

        const href = safeUrl(m.link_url);
        if (href) {
            const link = document.createElement("a");
            link.href = href;
            link.textContent = m.link_label || "Xem";
            link.className = "mt-2 block w-fit rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-500 hover:bg-red-100";
            bubble.append(link);
        }

        row.append(bubble);
        list.append(row);
        scrollDown();
        return row;
    };

    const showChips = (suggestions) => {
        chips.replaceChildren();
        (suggestions || []).slice(0, 4).forEach((text) => {
            const chip = document.createElement("button");
            chip.type = "button";
            chip.className =
                "shrink-0 whitespace-nowrap rounded-full border border-red-200 bg-white px-3 py-1 text-xs text-red-500 hover:bg-red-50 cursor-pointer";
            chip.textContent = text;
            chip.addEventListener("click", () => send(text));
            chips.append(chip);
        });
    };

    const typing = () => {
        const row = document.createElement("div");
        row.className = "flex justify-start";
        const bubble = document.createElement("div");
        bubble.className = "px-3 py-2 rounded-2xl rounded-bl-sm bg-white shadow-sm text-slate-400";
        bubble.setAttribute("aria-label", "Trợ lý đang trả lời");
        bubble.textContent = "Đang soạn câu trả lời…";
        row.append(bubble);
        list.append(row);
        scrollDown();
        return row;
    };

    const load = () => {
        if (loaded) return;
        loaded = true;
        call(urls.messages)
            .then((data) => {
                const messages = data.messages || [];
                if (!messages.length) {
                    add(WELCOME);
                    showChips(WELCOME.suggestions);
                    return;
                }
                messages.forEach(add);
                const lastBot = [...messages].reverse().find((m) => m.role !== "user");
                showChips(lastBot?.suggestions?.length ? lastBot.suggestions : WELCOME.suggestions);
            })
            .catch((err) => {
                loaded = false; // mở lại sẽ thử tải lại
                add(WELCOME);
                showChips(WELCOME.suggestions);
                if (err instanceof ChatError) console.warn("[chatbot]", err.message);
            });
    };

    async function send(text) {
        const message = (text ?? input.value).trim();
        if (!message || busy) return;
        busy = true;
        sendBtn.disabled = true;
        input.value = "";
        chips.replaceChildren();
        add({ role: "user", content: message });
        const pending = typing();

        try {
            const data = await call(urls.send, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify({ message }),
            });
            pending.remove();
            add({ role: "bot", content: data.reply, items: data.items, link_url: data.link_url, link_label: data.link_label });
            showChips(data.suggestions);
        } catch (err) {
            pending.remove();
            add({ role: "bot", content: err instanceof ChatError ? err.message : "Có lỗi xảy ra, bạn thử lại nhé." });
            showChips([message.length <= 40 ? message : "Món nào bán chạy?"]);
        } finally {
            busy = false;
            sendBtn.disabled = false;
            input.focus();
        }
    }

    const open = () => {
        panel.classList.remove("hidden");
        toggle.setAttribute("aria-expanded", "true");
        input.focus();
        load();
    };
    const close = () => {
        panel.classList.add("hidden");
        toggle.setAttribute("aria-expanded", "false");
    };

    toggle.addEventListener("click", () => (panel.classList.contains("hidden") ? open() : close()));
    document.getElementById("chatbot-close").addEventListener("click", close);
    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && !panel.classList.contains("hidden")) close();
    });
    form.addEventListener("submit", (e) => {
        e.preventDefault();
        send();
    });

    document.getElementById("chatbot-reset").addEventListener("click", () => {
        if (busy) return;
        call(urls.reset, {
            method: "POST",
            headers: { "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content },
        })
            .catch(() => {})
            .finally(() => {
                list.replaceChildren();
                add(WELCOME);
                showChips(WELCOME.suggestions);
            });
    });
}
