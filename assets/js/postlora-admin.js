(function () {
	if (typeof window.PostloraAdminConfig === 'undefined') {
		return;
	}
	var cfg = window.PostloraAdminConfig;

	var tabLinks = document.querySelectorAll('a[data-postlora-tab]');
	var tabPanels = document.querySelectorAll('[data-postlora-panel]');
	var tabInput = document.getElementById('postlora-active-tab-input');
	var saveBar = document.getElementById('postlora-save-bar');

	function activateTab(tab, updateHistory) {
		tabLinks.forEach(function (link) {
			var isActive = link.getAttribute('data-postlora-tab') === tab;
			link.classList.toggle('nav-tab-active', isActive);
		});
		tabPanels.forEach(function (panel) {
			panel.style.display = panel.getAttribute('data-postlora-panel') === tab ? '' : 'none';
		});
		if (tabInput) {
			tabInput.value = tab;
		}
		if (saveBar) {
			saveBar.style.display = tab === 'audit' ? 'none' : '';
		}
		if (updateHistory && window.history && window.history.replaceState) {
			var url = new URL(window.location.href);
			url.searchParams.set('tab', tab);
			url.searchParams.delete('updated');
			window.history.replaceState(null, '', url.toString());
		}
	}

	tabLinks.forEach(function (link) {
		link.addEventListener('click', function (ev) {
			ev.preventDefault();
			activateTab(link.getAttribute('data-postlora-tab') || 'ai', true);
		});
	});

	var modeRadios = document.querySelectorAll('input[name="postlora_ai_mode"]');
	var modeRows = document.querySelectorAll('tr[data-postlora-mode-row]');
	var out = document.getElementById('postlora-self-test-out');

	function syncModeRows() {
		var active = 'byom_cloud';
		modeRadios.forEach(function (r) {
			if (r.checked) {
				active = r.value;
			}
		});
		modeRows.forEach(function (row) {
			row.style.display = row.getAttribute('data-postlora-mode-row') === active ? '' : 'none';
		});
	}

	modeRadios.forEach(function (r) {
		r.addEventListener('change', function () {
			syncModeRows();
			if (out) {
				out.textContent = '';
			}
		});
	});
	syncModeRows();

	var byomPresets = cfg.byomPresets || {};
	var byomProviderSel = document.getElementById('postlora-byom-provider');
	var byomBaseUrlInput = document.getElementById('postlora-byom-base-url');
	var byomModelInput = document.getElementById('postlora-byom-model');
	var byomProtoBadge = document.getElementById('postlora-byom-protocol-badge');
	var labels = cfg.labels || {};

	function syncByomProtocolBadge() {
		if (!byomProtoBadge) {
			return;
		}
		var key = byomProviderSel ? byomProviderSel.value : 'openai';
		var urlVal = byomBaseUrlInput ? (byomBaseUrlInput.value || '').trim().toLowerCase() : '';
		var isAnthropic = key === 'anthropic' || urlVal.indexOf('api.anthropic.com') !== -1 || /\/messages\/?$/.test(urlVal);
		byomProtoBadge.textContent = isAnthropic ? labels.protoAnthropic : labels.protoOpenAI;
		byomProtoBadge.style.background = isAnthropic ? '#fef3c7' : '#eef2ff';
		byomProtoBadge.style.color = isAnthropic ? '#92400e' : '#3730a3';
	}

	if (byomProviderSel) {
		byomProviderSel.addEventListener('change', function () {
			var preset = byomPresets[byomProviderSel.value];
			if (preset && preset.base_url && byomBaseUrlInput) {
				byomBaseUrlInput.value = preset.base_url;
			}
			if (preset && preset.default_model && byomModelInput) {
				byomModelInput.value = preset.default_model;
			}
			syncByomProtocolBadge();
			if (out) {
				out.textContent = '';
			}
		});
	}
	if (byomBaseUrlInput) {
		byomBaseUrlInput.addEventListener('input', syncByomProtocolBadge);
	}
	syncByomProtocolBadge();

	var selfPresets = cfg.selfPresets || {};
	var selfProviderSel = document.getElementById('postlora-self-hosted-provider');
	var selfUrlInput = document.getElementById('postlora-self-hosted-url');
	var selfModelInput = document.getElementById('postlora-self-hosted-model');
	var selfProtoBadge = document.getElementById('postlora-self-hosted-protocol-badge');

	function syncSelfProtocolBadge() {
		if (!selfProtoBadge) {
			return;
		}
		var key = selfProviderSel ? selfProviderSel.value : 'ollama_native';
		var urlVal = selfUrlInput ? (selfUrlInput.value || '').trim().toLowerCase() : '';
		var isOllama = key === 'ollama_native' || /\/api\/chat\/?$/.test(urlVal);
		var isAnth = !isOllama && (key === 'custom_anth' || /\/messages\/?$/.test(urlVal));
		if (isOllama) {
			selfProtoBadge.textContent = labels.protoOllama;
			selfProtoBadge.style.background = '#dcfce7';
			selfProtoBadge.style.color = '#166534';
		} else if (isAnth) {
			selfProtoBadge.textContent = labels.protoAnthropic;
			selfProtoBadge.style.background = '#fef3c7';
			selfProtoBadge.style.color = '#92400e';
		} else {
			selfProtoBadge.textContent = labels.protoOpenAIV1;
			selfProtoBadge.style.background = '#eef2ff';
			selfProtoBadge.style.color = '#3730a3';
		}
	}

	if (selfProviderSel) {
		selfProviderSel.addEventListener('change', function () {
			var preset = selfPresets[selfProviderSel.value];
			if (preset && preset.base_url && selfUrlInput) {
				selfUrlInput.value = preset.base_url;
			}
			if (preset && preset.default_model && selfModelInput) {
				selfModelInput.value = preset.default_model;
			}
			syncSelfProtocolBadge();
			if (out) {
				out.textContent = '';
			}
		});
	}
	if (selfUrlInput) {
		selfUrlInput.addEventListener('input', syncSelfProtocolBadge);
	}
	syncSelfProtocolBadge();

	var btn = document.getElementById('postlora-self-test-btn');
	if (btn && out) {
		btn.addEventListener('click', function () {
			btn.disabled = true;
			out.style.color = '#475569';
			out.textContent = labels.runningSelfTest || 'Running self-test...';
			fetch(cfg.selfTestUrl, {
				method: 'POST',
				headers: { 'X-WP-Nonce': cfg.selfTestNonce },
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (d) {
					out.style.color = d.ok ? '#15803d' : '#b91c1c';
					out.textContent = d.message || (d.ok ? labels.passed : labels.failed);
				})
				.catch(function (e) {
					out.style.color = '#b91c1c';
					out.textContent = (e && e.message) || labels.networkError;
				})
				.finally(function () {
					btn.disabled = false;
				});
		});
	}

	var colorInput = document.getElementById('postlora-brand-color');
	var colorHex = document.getElementById('postlora-brand-color-hex');
	var colorReset = document.getElementById('postlora-brand-color-reset');
	if (colorInput && colorHex) {
		colorInput.addEventListener('input', function () {
			colorHex.textContent = colorInput.value;
		});
	}
	if (colorReset && colorInput && colorHex) {
		colorReset.addEventListener('click', function () {
			colorInput.value = '#143e31';
			colorHex.textContent = '#143e31';
		});
	}

	var importBtn = document.getElementById('postlora-import-policy-btn');
	var policyBox = document.getElementById('postlora-store-policy');
	if (importBtn && policyBox && cfg.suggestedPolicy) {
		importBtn.addEventListener('click', function () {
			policyBox.value = cfg.suggestedPolicy;
		});
	}
})();
