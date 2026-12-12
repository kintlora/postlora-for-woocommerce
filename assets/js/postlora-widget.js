(function () {
  if (typeof window.PostloraConfig === "undefined") return;
  var cfg = window.PostloraConfig;
  var root = document.getElementById("postlora-widget-root");
  if (!root) return;

  // Apply merchant brand accent color with automatic WCAG contrast foreground.
  if (cfg.brandColor && /^#[0-9a-f]{6}$/i.test(cfg.brandColor)) {
    root.style.setProperty("--pl-accent", cfg.brandColor);
    var hex = cfg.brandColor.slice(1);
    var r = parseInt(hex.slice(0, 2), 16);
    var g = parseInt(hex.slice(2, 4), 16);
    var b = parseInt(hex.slice(4, 6), 16);
    var yiq = (r * 299 + g * 587 + b * 114) / 1000;
    root.style.setProperty("--pl-accent-fg", yiq >= 165 ? "#0f172a" : "#ffffff");
  }

  // Avoid overlapping Kintlora's EU 2023/2673 bottom withdrawal footer bar when present.
  var euBar = document.querySelector(".kintlora-eu-footer-bar");
  if (euBar) {
    var rect = euBar.getBoundingClientRect();
    root.style.setProperty("--pl-bottom-offset", Math.max(20, Math.ceil(rect.height) + 16) + "px");
  }

  var state = {
    open: false,
    bootstrapped: false,
    loading: false,
    quickUsed: false,
    bootstrap: null,
    messages: [],
    verifiedOrder: null,
    verifiedEmail: "",
    accessToken: "",
    signedToolResult: null,
  };

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        if (k === "class") node.className = attrs[k];
        else if (k === "onclick") node.addEventListener("click", attrs[k]);
        else node.setAttribute(k, attrs[k]);
      });
    }
    (children || []).forEach(function (ch) {
      if (typeof ch === "string") node.appendChild(document.createTextNode(ch));
      else if (ch) node.appendChild(ch);
    });
    return node;
  }

  function bootstrapUrl(query) {
    // WordPress plain permalinks already use ?rest_route= for the REST path.
    return cfg.restBase + "/bootstrap" + (cfg.restBase.includes("?") ? "&" : "?") + query;
  }

  async function initBootstrap() {
    if (state.bootstrapped) return;
    var url = bootstrapUrl("lang=" + encodeURIComponent(cfg.siteLang || "en"));
    var res = await fetch(url, { credentials: "same-origin", cache: "no-store" });
    var data = await res.json();
    if (!res.ok || data.mode === "off") {
      // A full-page cache may still contain the launcher after the merchant opted out.
      root.replaceChildren();
      return;
    }
    state.bootstrap = data;
    state.bootstrapped = true;
    state.messages.push({ role: "assistant", content: data.strings.welcome });
  }

  function appendCard(cardNode) {
    var list = root.querySelector(".pl-messages");
    if (list) {
      list.appendChild(cardNode);
      list.scrollTop = list.scrollHeight;
    }
  }

  function renderVerifyCard() {
    var s = state.bootstrap.strings;
    var orderInput = el("input", { type: "text", placeholder: s.order_id_label });
    var emailInput = el("input", { type: "email", placeholder: s.email_label });
    var otpInput = el("input", { type: "text", placeholder: s.otp_label, style: "display:none" });
    var statusP = el("div", { style: "font-size:12px;color:#475569" });
    var sendBtn = el("button", { class: "pl-btn", type: "button" }, [s.send_code]);
    var verifyBtn = el("button", { class: "pl-btn", type: "button", style: "display:none" }, [s.verify_submit]);

    sendBtn.addEventListener("click", async function () {
      sendBtn.disabled = true;
      try {
        var r = await fetch(cfg.restBase + "/verification/send", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ order_id: orderInput.value.trim(), email: emailInput.value.trim() }),
        });
        var d = await r.json();
        statusP.textContent = d.message || "";
        otpInput.style.display = "block";
        verifyBtn.style.display = "inline-flex";
      } catch (e) {
        statusP.textContent = s.error_generic;
      } finally {
        sendBtn.disabled = false;
      }
    });

    verifyBtn.addEventListener("click", async function () {
      verifyBtn.disabled = true;
      try {
        var r = await fetch(cfg.restBase + "/orders/lookup", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            order_id: orderInput.value.trim(),
            email: emailInput.value.trim(),
            verification_code: otpInput.value.trim(),
            conversation_id: state.bootstrap.conversation_id,
          }),
        });
        var d = await r.json();
        if (!r.ok) {
          statusP.textContent = d.message || s.error_generic;
          return;
        }
        state.verifiedOrder = d.order;
        state.verifiedEmail = emailInput.value.trim();
        state.accessToken = d.access_token || "";
        state.signedToolResult = d.signed_tool_result || null;
        card.remove();
        await sendUserMessage("Order #" + d.order.order_number + " is now verified. Please help with my request.");
      } catch (e) {
        statusP.textContent = s.error_generic;
      } finally {
        verifyBtn.disabled = false;
      }
    });

    var card = el("div", { class: "pl-card" }, [
      el("h4", null, [s.verify_title]),
      el("div", null, [s.verify_desc]),
      orderInput,
      emailInput,
      sendBtn,
      otpInput,
      verifyBtn,
      statusP,
    ]);
    appendCard(card);
  }

  function renderConfirmReturnCard(confirmToken, summary) {
    var s = state.bootstrap.strings;
    var itemsText = (summary.items || [])
      .map(function (i) {
        return i.name + " x" + i.qty + " (" + summary.currency + " " + i.amount + ")";
      })
      .join("\n");
    var statusP = el("div", { style: "font-size:12px;color:#475569" });
    var confirmBtn = el("button", { class: "pl-btn", type: "button" }, [s.confirm_return_btn]);

    confirmBtn.addEventListener("click", async function () {
      confirmBtn.disabled = true;
      try {
        var r = await fetch(cfg.restBase + "/returns/submit", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            confirm_token: confirmToken,
            order_id: summary.order_id,
            email: state.verifiedEmail,
            access_token: state.accessToken,
            conversation_id: state.bootstrap.conversation_id,
          }),
        });
        var d = await r.json();
        if (!r.ok) {
          statusP.textContent = d.message || s.error_generic;
          return;
        }
        card.remove();
        var note = d.status === "approved" ? s.return_approved_note : s.return_pending_note;
        var extra = d.status === "approved" && d.return_instructions ? "\n" + d.return_instructions : "";
        state.messages.push({
          role: "assistant",
          content: s.return_submitted.replace("%s", d.return_id) + "\n" + note + extra,
        });
        render();
        if (d.credit_offer && d.credit_offer.accept_token) {
          renderCreditOfferCard(d.credit_offer);
        }
      } catch (e) {
        statusP.textContent = s.error_generic;
      } finally {
        confirmBtn.disabled = false;
      }
    });

    var card = el("div", { class: "pl-card" }, [
      el("h4", null, [s.confirm_return_title]),
      el("div", { style: "white-space:pre-wrap" }, [itemsText + "\nTotal: " + summary.currency + " " + summary.return_amount]),
      confirmBtn,
      statusP,
    ]);
    appendCard(card);
  }

  function renderCreditOfferCard(offer) {
    var s = state.bootstrap.strings;
    var statusP = el("div", { style: "font-size:12px;color:#475569" });
    var btn = el("button", { class: "pl-btn", type: "button" }, [
      s.credit_accept_btn + " (" + offer.currency + " " + offer.credit_amount + ")",
    ]);
    btn.addEventListener("click", async function () {
      btn.disabled = true;
      try {
        var r = await fetch(cfg.restBase + "/returns/accept-credit", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            return_id: offer.return_id,
            email: state.verifiedEmail,
            accept_token: offer.accept_token,
            conversation_id: state.bootstrap.conversation_id,
          }),
        });
        var d = await r.json();
        if (!r.ok) {
          statusP.textContent = d.message || s.error_generic;
          return;
        }
        card.remove();
        state.messages.push({ role: "assistant", content: s.credit_issued.replace("%s", d.coupon_code || "") });
        render();
      } catch (e) {
        statusP.textContent = s.error_generic;
      } finally {
        btn.disabled = false;
      }
    });
    var card = el("div", { class: "pl-card" }, [el("h4", null, [s.credit_offer_title]), btn, statusP]);
    appendCard(card);
  }

  function renderHandoffCard(reasonCode, prefillSummary) {
    var s = state.bootstrap.strings;
    var emailInput = el("input", { type: "email", placeholder: s.email_label, value: state.verifiedEmail || "" });
    var noteInput = el("textarea", { rows: "3", placeholder: s.handoff_note_label });
    var statusP = el("div", { style: "font-size:12px;color:#475569" });
    var btn = el("button", { class: "pl-btn", type: "button" }, [s.handoff_submit]);
    btn.addEventListener("click", async function () {
      btn.disabled = true;
      try {
        var r = await fetch(cfg.restBase + "/handoff", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            email: emailInput.value.trim(),
            note: noteInput.value.trim(),
            summary: prefillSummary || "",
            reason_code: reasonCode || "customer_request",
            order_id: state.verifiedOrder ? state.verifiedOrder.order_id : 0,
            access_token: state.accessToken || "",
            conversation_id: state.bootstrap.conversation_id,
          }),
        });
        var d = await r.json();
        if (!r.ok) {
          statusP.textContent = d.message || s.error_generic;
          return;
        }
        card.remove();
        state.messages.push({ role: "assistant", content: s.handoff_sent.replace("%s", d.ticket_id) });
        render();
      } catch (e) {
        statusP.textContent = s.error_generic;
      } finally {
        btn.disabled = false;
      }
    });
    var card = el("div", { class: "pl-card" }, [
      el("h4", null, [s.handoff_title]),
      el("div", null, [s.handoff_desc]),
      emailInput,
      noteInput,
      btn,
      statusP,
    ]);
    appendCard(card);
  }

  function renderLinkCard(title, desc, btnLabel, url) {
    var safeUrl = typeof url === "string" && /^https?:\/\//i.test(url.trim()) ? url.trim() : "";
    if (!safeUrl) return;
    var link = el("a", { class: "pl-btn", href: safeUrl, target: "_blank", rel: "noopener noreferrer" }, [btnLabel]);
    appendCard(el("div", { class: "pl-card" }, [el("h4", null, [title]), desc ? el("div", null, [desc]) : null, link]));
  }

  async function handleAction(action) {
    if (!action || !action.type) return;
    var s = state.bootstrap.strings;
    if (action.type === "request_order_verification") {
      renderVerifyCard();
    } else if (action.type === "confirm_return_card") {
      renderConfirmReturnCard(action.confirm_token, action.summary);
    } else if (action.type === "stage_return_local" && state.verifiedOrder) {
      // Managed mode tells browser to stage return locally on WP to mint authoritative confirm_token.
      var r = await fetch(cfg.restBase + "/returns/stage", {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          order_id: state.verifiedOrder.order_id,
          email: state.verifiedEmail,
          access_token: state.accessToken,
          items: action.items || [],
          reason_code: action.reason_code || "other",
          note: action.note || "",
        }),
      });
      var staged = await r.json();
      if (r.ok && staged.confirm_token) {
        renderConfirmReturnCard(staged.confirm_token, staged.summary);
      } else {
        renderHandoffCard("policy_exception", staged.message || "");
      }
    } else if (action.type === "eu_withdrawal_card") {
      var euUrl = action.url || state.bootstrap.eu_withdrawal_url;
      if (euUrl) renderLinkCard(s.eu_withdrawal_title, "", s.eu_withdrawal_btn, euUrl);
      else renderHandoffCard("customer_request", "");
    } else if (action.type === "photo_portal_card") {
      var pUrl = action.url || state.bootstrap.portal_url;
      if (pUrl) renderLinkCard(s.photo_portal_title, s.photo_portal_desc, s.photo_portal_btn, pUrl);
      else renderHandoffCard("customer_request", "");
    } else if (action.type === "handoff_to_human") {
      renderHandoffCard(action.reason_code, action.summary || "");
    } else if (action.type === "fair_use_fallback") {
      if (state.bootstrap.portal_url) {
        renderLinkCard(s.title, s.fair_use_fallback, s.photo_portal_btn, state.bootstrap.portal_url);
      }
      renderHandoffCard("other", "Fair-use fallback");
    }
  }

  async function sendUserMessage(text) {
    if (!text || state.loading) return;
    state.quickUsed = true;
    state.messages.push({ role: "user", content: text });
    state.loading = true;
    render();

    try {
      var data;
      if (state.bootstrap.mode === "managed") {
        if (!state.bootstrap.managed_endpoint || !state.bootstrap.managed_ticket) {
          throw new Error("Managed AI is unavailable");
        }
        // Check the current store setting before sending anything from an open chat.
        var status = await fetch(bootstrapUrl("check_managed=1"), {
          credentials: "same-origin",
          cache: "no-store",
        });
        if (!status.ok || (await status.json()).managed_endpoint !== state.bootstrap.managed_endpoint) {
          throw new Error("Managed AI settings changed");
        }
        var rManaged = await fetch(state.bootstrap.managed_endpoint + "/v1/chat", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            bootstrap_ticket: state.bootstrap.managed_ticket,
            signed_tool_result: state.signedToolResult,
            messages: state.messages.slice(-10),
          }),
        });
        data = await rManaged.json();
      } else {
        var rLocal = await fetch(cfg.restBase + "/chat", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            lang: state.bootstrap.lang,
            messages: state.messages.slice(-10),
            order_id: state.verifiedOrder ? state.verifiedOrder.order_id : "",
            email: state.verifiedEmail,
            access_token: state.accessToken,
          }),
        });
        data = await rLocal.json();
      }

      if (data && data.reply) {
        state.messages.push({ role: "assistant", content: data.reply });
      } else {
        state.messages.push({ role: "assistant", content: (data && data.message) || state.bootstrap.strings.error_generic });
      }
      state.loading = false;
      render();
      if (data && data.action) {
        await handleAction(data.action);
      }
    } catch (e) {
      state.messages.push({ role: "assistant", content: state.bootstrap.strings.error_generic });
      state.loading = false;
      render();
    }
  }

  function render() {
    root.innerHTML = "";
    if (!state.open) {
      var label = state.bootstrap
        ? state.bootstrap.strings.launcher_label || state.bootstrap.strings.title
        : cfg.launcherLabel || "Order & Returns";
      root.appendChild(
        el(
          "button",
          {
            class: "pl-launcher",
            type: "button",
            onclick: async function () {
              state.open = true;
              await initBootstrap();
              if (state.bootstrapped) render();
            },
          },
          [label]
        )
      );
      return;
    }

    var s = state.bootstrap.strings;
    var input = el("input", { type: "text", placeholder: s.input_placeholder });
    var sendBtn = el("button", { class: "pl-btn", type: "submit" }, [state.loading ? "..." : s.send]);
    if (state.loading) sendBtn.disabled = true;

    var form = el("form", { class: "pl-input-row" }, [input, sendBtn]);
    form.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var val = input.value.trim();
      if (val) {
        input.value = "";
        sendUserMessage(val);
      }
    });

    var msgNodes = state.messages.map(function (m) {
      return el("div", { class: "pl-msg " + (m.role === "user" ? "pl-msg-user" : "pl-msg-bot") }, [m.content]);
    });

    if (!state.quickUsed && !state.loading && state.messages.length === 1) {
      var quickRow = el("div", { class: "pl-quick-actions", role: "group", "aria-label": s.title }, [
        el(
          "button",
          {
            class: "pl-quick-chip",
            type: "button",
            onclick: function () {
              sendUserMessage(s.quick_track_prompt || s.quick_track_label || "Track my order");
            },
          },
          [s.quick_track_label || "Track my order"]
        ),
        el(
          "button",
          {
            class: "pl-quick-chip",
            type: "button",
            onclick: function () {
              sendUserMessage(s.quick_return_prompt || s.quick_return_label || "Start a return");
            },
          },
          [s.quick_return_label || "Start a return"]
        ),
        el(
          "button",
          {
            class: "pl-quick-chip",
            type: "button",
            onclick: function () {
              state.quickUsed = true;
              render();
              renderHandoffCard("customer_request", "");
            },
          },
          [s.quick_human_label || s.talk_to_human]
        ),
      ]);
      msgNodes.push(quickRow);
    }

    var list = el("div", { class: "pl-messages" }, msgNodes);

    var panel = el("div", { class: "pl-panel", role: "dialog", "aria-label": s.title }, [
      el("div", { class: "pl-header" }, [
        el("span", { class: "pl-header-title" }, [s.title]),
        el("div", { class: "pl-header-actions" }, [
          el(
            "button",
            {
              class: "pl-header-btn",
              type: "button",
              onclick: function () {
                renderHandoffCard("customer_request", "");
              },
            },
            [s.talk_to_human]
          ),
          el(
            "button",
            {
              class: "pl-header-btn",
              type: "button",
              onclick: function () {
                state.open = false;
                render();
              },
            },
            ["×"]
          ),
        ]),
      ]),
      el("div", { class: "pl-disclosure" }, [s.ai_disclosure]),
      list,
      form,
    ]);

    root.appendChild(panel);
    list.scrollTop = list.scrollHeight;
  }

  render();
})();
