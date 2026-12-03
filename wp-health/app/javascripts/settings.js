(function () {
	'use strict';

	const cfg = window.wpUmbrellaSettings;
	const root = document.querySelector('.module-wp-health');
	if (!cfg || !root) {
		return;
	}

	const i18n = cfg.i18n || {};
	const $ = (selector, el) => (el || document).querySelector(selector);
	const $$ = (selector, el) => Array.prototype.slice.call((el || document).querySelectorAll(selector));
	const escapeHtml = (value) => (typeof wpUmbrellaEscapeHtml === 'function' ? wpUmbrellaEscapeHtml(value) : String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])));
	const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	// The backend's egress pool (BACKEND_V4_IPS in apps/worker/src/Core/OutputIps.ts).
	// It has no IPv6 egress.
	const IPV4 = [
		'62.210.102.57',
		'62.210.102.58',
		'62.210.102.67',
		'62.210.102.72',
	];

	const ICONS = {
		spinner: '<svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3"/></svg>',
		ok: '<svg class="h-4 w-4 text-ds-success-500" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>',
		ko: '<svg class="h-4 w-4 text-ds-destructive-500" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>',
	};

	function copyText(text, button) {
		const done = () => {
			const label = button.textContent;
			button.textContent = i18n.copied;
			setTimeout(() => { button.textContent = label; }, 2000);
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done, () => {});
			return;
		}
		const area = document.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly', '');
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild(area);
		area.select();
		document.execCommand('copy');
		document.body.removeChild(area);
		done();
	}

	function post(body) {
		return wpUmbrellaPostAjax(cfg.ajaxUrl, body);
	}

	function reload() {
		window.location.reload();
	}

	/* Toast */
	const toastEl = $('.js-wpu-toast', root);
	let toastTimer = null;
	function toast(text, tone) {
		if (!toastEl) {
			return;
		}
		$('.js-wpu-toast-text', toastEl).textContent = text;
		$('.js-wpu-toast-ok', toastEl).classList.toggle('hidden', tone === 'error');
		$('.js-wpu-toast-ko', toastEl).classList.toggle('hidden', tone !== 'error');
		toastEl.classList.add('is-open');
		clearTimeout(toastTimer);
		toastTimer = setTimeout(() => toastEl.classList.remove('is-open'), tone === 'error' ? 6000 : 4000);
	}

	/* Dialog */
	const modal = $('.js-wpu-modal', root);
	const MARKS = { success: 'M9.2 12.2l1.9 1.9 3.7-3.9', error: 'M10 10l4 4M14 10l-4 4', warning: 'M12 8.6v3.6M12 15.2v.1' };
	const EMBLEMS = { success: 'is-sealed', error: 'is-failed', warning: 'is-warned' };
	let dialogClose = null;
	let dialogCloseTimer = null;
	let dialogReturnFocus = null;

	function closeDialog() {
		if (!modal || !modal.classList.contains('is-open')) {
			return;
		}
		modal.classList.add('is-closing');
		clearTimeout(dialogCloseTimer);
		dialogCloseTimer = setTimeout(() => {
			modal.classList.remove('is-open', 'is-closing');
			if (dialogReturnFocus && document.contains(dialogReturnFocus)) {
				dialogReturnFocus.focus();
			}
		}, reduceMotion ? 0 : 140);
	}

	function openDialog(options) {
		if (!modal) {
			return;
		}
		const tone = options.tone || 'success';
		$('.js-wpu-modal-emblem', modal).className = 'js-wpu-modal-emblem wpu-sec-emblem mx-auto ' + EMBLEMS[tone];
		$('.js-wpu-modal-mark', modal).setAttribute('d', MARKS[tone]);
		$('.js-wpu-modal-title', modal).textContent = options.title || '';
		$('.js-wpu-modal-text', modal).textContent = options.text || '';

		const chip = $('.js-wpu-modal-chip', modal);
		chip.classList.toggle('hidden', !options.chip);
		chip.classList.toggle('inline-flex', !!options.chip);
		if (options.chip) {
			$('.js-wpu-modal-site', chip).textContent = options.chip.site || '';
			$('.js-wpu-modal-ws', chip).textContent = options.chip.workspace || '';
			$('.js-wpu-modal-ws', chip).classList.toggle('hidden', !options.chip.workspace);
			$('.js-wpu-modal-arrow', chip).classList.toggle('hidden', !options.chip.workspace);
		}

		const go = $('.js-wpu-modal-go', modal);
		const goOptions = options.go || { label: i18n.close };
		$('.js-wpu-modal-go-label', go).textContent = goOptions.label;
		$('.js-wpu-modal-go-icon', go).classList.toggle('hidden', !goOptions.external);
		if (goOptions.href) {
			go.setAttribute('href', goOptions.href);
			go.setAttribute('target', '_blank');
			go.setAttribute('rel', 'noopener');
			go.removeAttribute('role');
		} else {
			go.setAttribute('href', '#');
			go.setAttribute('role', 'button');
			go.removeAttribute('target');
			go.removeAttribute('rel');
		}
		go.onclick = (event) => {
			if (!goOptions.href) {
				event.preventDefault();
			}
			if (modal.classList.contains('is-closing')) {
				return;
			}
			(goOptions.onClick || closeDialog)();
		};
		go.onkeydown = (event) => {
			if (!goOptions.href && event.key === ' ') {
				event.preventDefault();
				go.click();
			}
		};

		const alt = $('.js-wpu-modal-alt', modal);
		alt.classList.toggle('hidden', !options.alt);
		alt.classList.toggle('flex', !!options.alt);
		alt.onclick = null;
		if (options.alt) {
			alt.textContent = options.alt.label;
			alt.onclick = () => {
				if (modal.classList.contains('is-closing')) {
					return;
				}
				closeDialog();
				if (options.alt.onClick) {
					options.alt.onClick();
				}
			};
		}

		dialogClose = options.onClose || closeDialog;
		dialogReturnFocus = document.activeElement;
		clearTimeout(dialogCloseTimer);
		modal.classList.remove('is-open', 'is-closing');
		void modal.offsetWidth;
		modal.classList.add('is-open');
		go.focus();
	}

	if (modal) {
		$('.js-wpu-modal-close', modal).addEventListener('click', () => dialogClose && dialogClose());
		modal.addEventListener('click', (event) => {
			if (event.target === modal && dialogClose) {
				dialogClose();
			}
		});
		document.addEventListener('keydown', (event) => {
			if (!modal.classList.contains('is-open')) {
				return;
			}
			if (event.key === 'Escape') {
				event.preventDefault();
				if (dialogClose) {
					dialogClose();
				}
				return;
			}
			if (event.key === 'Tab') {
				const focusable = $$('a[href], button:not([disabled])', modal).filter((el) => el.offsetParent !== null);
				if (!focusable.length) {
					return;
				}
				const first = focusable[0];
				const last = focusable[focusable.length - 1];
				if (event.shiftKey && document.activeElement === first) {
					event.preventDefault();
					last.focus();
				} else if (!event.shiftKey && document.activeElement === last) {
					event.preventDefault();
					first.focus();
				} else if (!modal.contains(document.activeElement)) {
					event.preventDefault();
					first.focus();
				}
			}
		});
	}

	function openRightsError(code, from) {
		if (code === 'network_admin_required') {
			openDialog({
				tone: 'warning',
				title: i18n.network_title,
				text: from === 'register' ? i18n.register_network_admin_required : i18n.network_admin_required,
				go: { label: i18n.close },
			});
			return;
		}
		openDialog({
			tone: 'error',
			title: i18n.rights_title,
			text: from === 'register' ? i18n.register_not_authorized : i18n.not_authorized,
			go: { label: i18n.reload_page, onClick: reload },
			alt: { label: i18n.close },
		});
	}

	/* Brand transition, then the server renders the connected page */
	function toConnectedPage() {
		closeDialog();
		const wipe = $('.js-wpu-brand-wipe', root);
		if (reduceMotion || !wipe) {
			reload();
			return;
		}
		wipe.classList.add('is-on');
		setTimeout(() => $('.js-wpu-brand-mark', wipe).classList.add('is-on'), 150);
		setTimeout(reload, 900);
	}

	function openConnected(workspace) {
		openDialog({
			tone: 'success',
			title: i18n.connected_title,
			text: i18n.connected_text,
			chip: { site: cfg.siteHost, workspace: workspace },
			go: { label: i18n.go_to_dashboard, href: cfg.appUrl, external: true, onClick: toConnectedPage },
			onClose: toConnectedPage,
		});
	}

	/* Inline boxes */
	function box(tone, title, bodyHtml) {
		const danger = tone === 'danger';
		const colors = danger ? 'border-ds-destructive-300 bg-ds-destructive-50 text-ds-destructive-700' : 'border-ds-alert-300 bg-ds-alert-50 text-ds-alert-900';
		return '<div class="wpu-inline-in ' + (danger ? 'is-danger ' : '') + 'rounded-lg border border-solid ' + colors + ' p-4 text-left">'
			+ '<p class="m-0 text-sm font-semibold">' + escapeHtml(title) + '</p>'
			+ '<div class="mt-1 space-y-3 text-sm [&_p]:m-0">' + bodyHtml + '</div></div>';
	}

	const smallButton = 'cursor-pointer rounded-md border border-solid border-current bg-white px-3 py-1.5 text-sm font-medium text-ds-neutral-900 hover:bg-ds-neutral-50';

	function failureBox(failure) {
		return box('danger', i18n.request_failed_title, '<p>' + wpUmbrellaAjaxFailureHtml(failure) + '</p>');
	}

	function firewallBox() {
		const ipRow = (ip) => '<li class="m-0 flex items-center gap-3"><code class="flex-1 break-all rounded-md bg-white px-3 py-1.5 font-mono text-xs text-ds-neutral-900">' + escapeHtml(ip) + '</code>'
			+ '<button type="button" class="js-wpu-copy shrink-0 ' + smallButton + '" data-copy="' + escapeHtml(ip) + '">' + i18n.copy_this_ip + '</button></li>';
		let body = '<p>' + i18n.connection_issue_intro + '</p>'
			+ '<p class="font-semibold">' + i18n.connection_issue_resolve + '</p>'
			+ '<p>' + i18n.connection_issue_whitelist + '</p>'
			+ '<div><div class="flex flex-wrap items-center justify-between gap-2"><span class="font-medium">' + i18n.ipv4_label + '</span>'
			+ '<button type="button" class="js-wpu-copy ' + smallButton + '" data-copy="' + escapeHtml(IPV4.join('\n')) + '">' + i18n.copy_all_ips_v4 + '</button></div>'
			+ '<ul class="m-0 mt-2 list-none space-y-1.5 p-0">' + IPV4.map(ipRow).join('') + '</ul></div>'
			+ '<p>' + i18n.connection_issue_rest_api + '</p>';
		if (i18n.connection_issue_guide) {
			body += '<p>' + i18n.connection_issue_guide + '</p>';
		}
		if (i18n.connection_issue_support) {
			body += '<p>' + i18n.connection_issue_support + '</p>';
		}
		return box('alert', i18n.connection_issue_title, body);
	}

	function criticalBox(criticalError) {
		const error = criticalError || {};
		const file = error.file ? escapeHtml(error.file) + (error.line ? ':' + escapeHtml(error.line) : '') : '';
		let body = '<p>' + i18n.critical_error_intro + '</p>'
			+ '<p class="font-medium">' + i18n.critical_error_reported + '</p>'
			+ '<code class="block break-words rounded-md bg-white px-3 py-2 font-mono text-xs text-ds-neutral-900">' + escapeHtml(error.message || i18n.unknown_php_error) + '</code>';
		if (file) {
			body += '<code class="block break-all rounded-md bg-white px-3 py-2 font-mono text-xs text-ds-neutral-900">' + file + '</code>';
		}
		body += '<p class="font-medium">' + i18n.critical_error_how_to + '</p>'
			+ '<ol class="m-0 list-decimal space-y-1 pl-5"><li class="m-0">' + i18n.critical_error_step_panel + '</li><li class="m-0">' + i18n.critical_error_step_rename + '</li><li class="m-0">' + i18n.critical_error_step_reload + '</li></ol>';
		if (i18n.critical_error_footer) {
			body += '<p>' + i18n.critical_error_footer + '</p>';
		}
		return box('danger', i18n.critical_error_title, body);
	}

	function showIn(container, html) {
		container.innerHTML = html;
		container.classList.remove('hidden');
		$$('.js-wpu-copy', container).forEach((button) => {
			button.addEventListener('click', () => copyText(button.getAttribute('data-copy'), button));
		});
	}

	function clearIn(container) {
		container.innerHTML = '';
		container.classList.add('hidden');
	}

	function renderValidateError(code, criticalError, ui) {
		const connError = ui.connError;
		switch (code) {
			case 'not_authorized':
			case 'network_admin_required':
				openRightsError(code, 'validate');
				break;
			case 'api_key_invalid':
				showIn(connError, box('danger', i18n.api_key_invalid_title, '<p>' + escapeHtml(i18n.api_key_invalid) + '</p>'));
				break;
			case 'limit_excedeed':
				showIn(connError, box('danger', i18n.limit_exceeded_title, '<p>' + escapeHtml(i18n.limit_exceeded_trial) + '</p>'));
				break;
			case 'api_unreachable':
				showIn(connError, box('alert', i18n.api_unreachable_title, '<p>' + escapeHtml(i18n.api_unreachable_text) + '</p><button type="button" class="js-wpu-retry ' + smallButton + '">' + escapeHtml(i18n.try_again) + '</button>'));
				$('.js-wpu-retry', connError).addEventListener('click', ui.retry);
				break;
			case 'unverified_channel':
				showIn(connError, box('alert', i18n.unverified_channel_title, '<p>' + escapeHtml(i18n.unverified_channel_text) + '</p>'));
				break;
			case 'certificate_unverified':
				showIn(connError, box('danger', i18n.certificate_unverified_title, '<p>' + escapeHtml(i18n.certificate_unverified_text) + '</p><button type="button" class="js-wpu-retry ' + smallButton + '">' + escapeHtml(i18n.try_again) + '</button>'));
				$('.js-wpu-retry', connError).addEventListener('click', ui.retry);
				break;
			case 'http_auth_required':
			case 'http_auth_invalid':
				ui.showHttpAuth(code);
				break;
			case 'wordpress_critical_error':
				showIn(connError, criticalBox(criticalError));
				break;
			case 'failed_authorize_wordpress':
			case 'rest_forbidden':
			default:
				showIn(connError, firewallBox());
				break;
		}
	}

	/* Securing overlay over the identification half */
	const securing = $('.js-wpu-securing', root);
	let securingStepTimer = null;
	let securingTrickleTimer = null;

	function setSecuringStep(text) {
		const step = $('.js-wpu-securing-step', securing);
		step.style.opacity = '0';
		setTimeout(() => {
			step.textContent = text;
			step.style.opacity = '1';
		}, 180);
	}

	function lockIdSide(on) {
		$$('.js-wpu-id-side form', root).forEach((el) => {
			el.inert = on;
		});
		securing.classList.toggle('hidden', !on);
		securing.classList.toggle('flex', on);
	}

	function startSecuring() {
		const steps = i18n.securing_steps || [];
		const fill = $('.js-wpu-securing-fill', securing);
		let index = 0;
		let pct = 8;
		$('.js-wpu-securing-step', securing).textContent = steps[0] || '';
		fill.style.width = pct + '%';
		lockIdSide(true);
		clearInterval(securingStepTimer);
		clearInterval(securingTrickleTimer);
		securingStepTimer = setInterval(() => {
			if (index >= steps.length - 1) {
				clearInterval(securingStepTimer);
				return;
			}
			index++;
			setSecuringStep(steps[index]);
		}, 700);
		securingTrickleTimer = setInterval(() => {
			pct += Math.max(0.4, (92 - pct) * 0.07);
			if (pct > 92) {
				pct = 92;
			}
			fill.style.width = pct + '%';
		}, 320);
	}

	function stopSecuring(success) {
		clearInterval(securingStepTimer);
		clearInterval(securingTrickleTimer);
		if (success) {
			$('.js-wpu-securing-fill', securing).style.width = '100%';
			setSecuringStep(i18n.securing_done);
			$('.wpu-sec-emblem', securing).classList.add('is-sealed');
			return;
		}
		lockIdSide(false);
	}

	function setButtonBusy(button, busy) {
		if (busy) {
			button.disabled = true;
			button.innerHTML = ICONS.spinner + '<span>' + escapeHtml(button.getAttribute('data-busy-label')) + '</span>';
			button.setAttribute('aria-busy', 'true');
			return;
		}
		button.textContent = button.getAttribute('data-label');
		button.removeAttribute('aria-busy');
	}

	/* API key form */
	function setupKeyForm(form) {
		const context = form.getAttribute('data-context');
		const usesOverlay = context === 'onboarding' && !!securing;
		const input = $('input[name="apiKey"]', form);
		const select = $('select[name="workspaces"]', form);
		const workspace = $('.js-wpu-workspace', form);
		const workspaceMessage = $('.js-wpu-ws-message', form);
		const submit = $('.js-wpu-key-submit', form);
		const status = $('.js-wpu-key-status', form);
		const message = $('.js-wpu-key-message', form);
		const connError = $('.js-wpu-conn-error', form);
		const httpAuth = $('.js-wpu-http-auth', form);
		const httpMessage = $('.js-wpu-http-msg', form);

		let workspaceSelected = null;
		let workspaceName = '';
		let lastChecked = '';
		let checkTimer = null;
		let checkSequence = 0;

		function setMessage(html, tone) {
			const tones = { error: 'wpu-inline-in text-ds-destructive-700', muted: 'text-ds-neutral-500', success: 'text-ds-success-700' };
			message.className = 'js-wpu-key-message m-0 mt-1.5 min-h-5 text-sm ' + (tones[tone] || '');
			message.innerHTML = html || '';
		}

		function setWorkspaceOpen(open) {
			workspace.classList.toggle('is-open', open);
			workspace.inert = !open;
		}

		function setHttpMessage(text, tone) {
			httpMessage.textContent = text || '';
			httpMessage.className = 'js-wpu-http-msg m-0 mt-1.5 text-sm ' + (tone === 'error' ? 'text-ds-destructive-700' : 'text-ds-alert-900') + (text ? '' : ' hidden');
		}

		function resetCheck() {
			lastChecked = '';
			workspaceSelected = null;
			workspaceName = '';
			status.innerHTML = '';
			setMessage('');
			setWorkspaceOpen(false);
			workspaceMessage.classList.add('hidden');
			submit.disabled = true;
		}

		async function checkKey(apiKey) {
			lastChecked = apiKey;
			const sequence = ++checkSequence;
			status.innerHTML = ICONS.spinner;
			status.classList.add('text-ds-neutral-500');
			setMessage(escapeHtml(i18n.checking), 'muted');

			const body = new FormData(form);
			body.delete('_wpnonce');
			body.delete('action');
			body.append('_wpnonce', $('#nonce_wp_umbrella_check_api_key', form).value);
			body.append('action', 'wp_umbrella_check_api_key');
			body.append('api_key', apiKey);

			const { json, failure } = await post(body);
			if (sequence !== checkSequence) {
				return;
			}

			if (failure) {
				status.innerHTML = ICONS.ko;
				setMessage(wpUmbrellaAjaxFailureHtml(failure), 'error');
				return;
			}

			const { code, ...rest } = json?.data || {};
			const { workspaces = [] } = rest;

			if (code !== 'success' && code !== 'project_not_exist') {
				status.innerHTML = ICONS.ko;
				switch (code) {
					case 'not_authorized':
					case 'network_admin_required':
						setMessage('');
						openRightsError(code, 'check');
						break;
					case 'api_key_invalid':
						setMessage(escapeHtml(i18n.api_key_invalid), 'error');
						break;
					case 'limit_excedeed':
						setMessage(escapeHtml(i18n.limit_exceeded_free_plan), 'error');
						break;
					case 'certificate_unverified':
						setMessage('<strong>' + escapeHtml(i18n.certificate_unverified_title) + '</strong> ' + escapeHtml(i18n.certificate_unverified_text), 'error');
						break;
					default:
						setMessage(i18n.api_key_invalid_support, 'error');
						break;
				}
				return;
			}

			status.innerHTML = ICONS.ok;
			setMessage(escapeHtml(i18n.key_valid), 'success');

			if (workspaces.length > 1) {
				select.innerHTML = '';
				const placeholder = document.createElement('option');
				placeholder.value = '-1';
				placeholder.textContent = i18n.select_a_workspace;
				select.appendChild(placeholder);
				workspaces.forEach((item) => {
					const option = document.createElement('option');
					option.value = item.api_key;
					option.textContent = item.name;
					select.appendChild(option);
				});
				setWorkspaceOpen(true);
				submit.disabled = true;
			} else if (workspaces.length === 1) {
				workspaceSelected = workspaces[0].api_key;
				workspaceName = workspaces[0].name || '';
				submit.disabled = false;
			} else {
				workspaceSelected = apiKey;
				submit.disabled = false;
			}
		}

		input.addEventListener('input', (event) => {
			clearTimeout(checkTimer);
			const apiKey = input.value.trim();
			if (apiKey === lastChecked) {
				return;
			}
			checkSequence++;
			resetCheck();
			if (apiKey.length < 5) {
				return;
			}
			checkTimer = setTimeout(() => checkKey(apiKey), event.inputType === 'insertFromPaste' ? 0 : 500);
		});

		select.addEventListener('change', () => {
			const chosen = select.value !== '-1';
			workspaceSelected = chosen ? select.value : null;
			workspaceName = chosen ? select.options[select.selectedIndex].text : '';
			workspaceMessage.classList.add('hidden');
			submit.disabled = !chosen;
		});

		function onConnected() {
			if (context === 'onboarding') {
				setTimeout(() => openConnected(workspaceName), usesOverlay && !reduceMotion ? 900 : 0);
				return;
			}
			toast(context === 'reconnect' ? i18n.reconnected : i18n.key_updated);
			setTimeout(reload, 1200);
		}

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (submit.disabled) {
				return;
			}
			clearIn(connError);
			setHttpMessage('');
			workspaceMessage.classList.add('hidden');

			const body = new FormData(form);
			body.delete('_wpnonce');
			body.delete('action');
			body.append('_wpnonce', $('#nonce_wp_umbrella_valid_api_key', form).value);
			body.append('action', 'wp_umbrella_valid_api_key');

			if (workspaceSelected) {
				body.delete('api_key');
				body.append('api_key', workspaceSelected);
			} else if (body.get('workspaces') === '-1') {
				workspaceMessage.classList.remove('hidden');
				return;
			}

			if (usesOverlay) {
				submit.disabled = true;
				startSecuring();
			} else {
				setButtonBusy(submit, true);
			}

			const { json, failure } = await post(body);
			const data = failure?.type === 'php_fatal' ? { code: 'wordpress_critical_error', critical_error: failure.critical_error } : (json?.data || {});
			const { code, critical_error } = data;
			const success = !failure || failure.type === 'php_fatal' ? code === 'success' : false;

			if (usesOverlay) {
				stopSecuring(success);
			} else {
				setButtonBusy(submit, false);
			}

			if (success) {
				submit.disabled = true;
				onConnected();
				return;
			}

			submit.disabled = false;

			if (failure && failure.type !== 'php_fatal') {
				showIn(connError, failureBox(failure));
				return;
			}

			renderValidateError(code, critical_error, {
				connError,
				retry: () => {
					if (typeof form.requestSubmit === 'function') {
						form.requestSubmit();
					} else {
						submit.click();
					}
				},
				showHttpAuth: (httpCode) => {
					httpAuth.classList.remove('hidden');
					setHttpMessage(httpCode === 'http_auth_invalid' ? i18n.http_auth_invalid_text : i18n.http_auth_required_text, httpCode === 'http_auth_invalid' ? 'error' : 'alert');
					$('input', httpAuth).focus();
				},
			});
		});

		return { focus: () => input.focus() };
	}

	const keyForm = $('.js-wpu-key-form', root);
	const keyFormApi = keyForm ? setupKeyForm(keyForm) : null;

	const revealKeyForm = () => {
		const keyPanel = $('.js-wpu-key-panel', root);
		if (keyPanel) {
			keyPanel.classList.remove('hidden');
		}
		$$('.js-wpu-connect-use-key', root).forEach((toggle) => toggle.setAttribute('aria-expanded', 'true'));
		if (keyFormApi) {
			keyFormApi.focus();
		}
	};

	/* Connect with WP Umbrella */
	const connectForm = $('.js-wpu-connect-form', root);
	if (connectForm && cfg.connect) {
		const connectSubmit = $('.js-wpu-connect-submit', connectForm);
		const connectError = $('.js-wpu-connect-error', connectForm);
		const connectHttpAuth = $('.js-wpu-connect-http-auth', connectForm);
		const connectHttpMessage = $('.js-wpu-connect-http-msg', connectForm);
		const useKey = $('.js-wpu-connect-use-key', connectForm);
		const CONNECT_MESSAGES = {
			access_denied: ['alert', i18n.connect_access_denied],
			invalid_grant: ['danger', i18n.connect_invalid_grant],
			invalid_state: ['danger', i18n.connect_invalid_state],
			limit_excedeed: ['danger', i18n.connect_limit_excedeed],
			trial_expired: ['danger', i18n.connect_trial_expired],
			site_mismatch: ['danger', i18n.connect_site_mismatch],
			access_revoked: ['danger', i18n.connect_access_revoked],
			rate_limited: ['alert', i18n.connect_rate_limited],
			http_auth_unavailable: ['danger', i18n.connect_http_auth_unavailable],
			failed_pairing: ['danger', i18n.connect_failed],
			failed_create: ['danger', i18n.connect_failed],
			failed_create_project: ['danger', i18n.connect_failed],
			plugin_outdated: ['danger', i18n.connect_failed],
			missing_params: ['danger', i18n.connect_failed],
			invalid_request: ['danger', i18n.connect_failed],
			connect_unavailable: ['danger', i18n.connect_failed],
			unknown_error: ['danger', i18n.connect_failed],
			internal_error: ['danger', i18n.connect_failed],
		};

		const VALIDATE_ERROR_CODES = ['not_authorized', 'network_admin_required', 'api_unreachable', 'certificate_unverified', 'unverified_channel', 'http_auth_required', 'http_auth_invalid', 'wordpress_critical_error', 'failed_authorize_wordpress', 'fetch_error', 'rest_forbidden'];

		const setConnectHttpMessage = (text, tone) => {
			connectHttpMessage.textContent = text || '';
			connectHttpMessage.className = 'js-wpu-connect-http-msg m-0 mt-1.5 text-sm ' + (tone === 'error' ? 'text-ds-destructive-700' : 'text-ds-alert-900') + (text ? '' : ' hidden');
		};

		const startConnect = () => {
			if (typeof connectForm.requestSubmit === 'function') {
				connectForm.requestSubmit();
			} else {
				connectSubmit.click();
			}
		};

		const renderConnectError = (code, criticalError) => {
			const message = CONNECT_MESSAGES[code] || (VALIDATE_ERROR_CODES.includes(code) ? null : CONNECT_MESSAGES.unknown_error);
			if (message) {
				showIn(connectError, box(message[0], i18n.connect_error_title, '<p>' + escapeHtml(message[1]) + '</p>'));
				return;
			}
			renderValidateError(code, criticalError, {
				connError: connectError,
				retry: startConnect,
				showHttpAuth: (httpCode) => {
					connectHttpAuth.classList.remove('hidden');
					setConnectHttpMessage(httpCode === 'http_auth_invalid' ? i18n.http_auth_invalid_text : i18n.connect_http_auth_required, httpCode === 'http_auth_invalid' ? 'error' : 'alert');
					$('input', connectHttpAuth).focus();
				},
			});
		};

		const clearConnectQuery = () => {
			const url = new URL(window.location.href);
			url.searchParams.delete('wpu_connect');
			url.searchParams.delete('wpu_connect_error');
			window.history.replaceState(null, '', url.toString());
		};

		if (useKey) {
			useKey.addEventListener('click', revealKeyForm);
		}

		connectForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (connectSubmit.disabled) {
				return;
			}
			clearIn(connectError);
			setConnectHttpMessage('');
			setButtonBusy(connectSubmit, true);

			const body = new FormData(connectForm);
			body.delete('_wpnonce');
			body.append('_wpnonce', $('#nonce_wp_umbrella_connect_start', connectForm).value);
			body.append('action', 'wp_umbrella_connect_start');

			const { json, failure } = await post(body);
			const data = json?.data || {};

			if (!failure && json?.success && typeof data.authorize_url === 'string') {
				window.location.assign(data.authorize_url);
				return;
			}

			setButtonBusy(connectSubmit, false);
			connectSubmit.disabled = false;

			if (failure) {
				showIn(connectError, failureBox(failure));
				return;
			}

			renderConnectError(data.code);
		});

		if (cfg.connect.error) {
			clearConnectQuery();
			if (cfg.connect.error === 'not_authorized' || cfg.connect.error === 'network_admin_required') {
				openRightsError(cfg.connect.error, 'validate');
			} else {
				renderConnectError(cfg.connect.error);
			}
		} else if (cfg.connect.finish && securing) {
			clearConnectQuery();
			(async () => {
				connectSubmit.disabled = true;
				startSecuring();

				const body = new FormData();
				body.append('action', 'wp_umbrella_connect_finish');
				body.append('_wpnonce', cfg.connect.finishNonce);

				const { json, failure } = await post(body);
				const data = failure?.type === 'php_fatal' ? { code: 'wordpress_critical_error', critical_error: failure.critical_error } : (json?.data || {});
				const success = !failure || failure.type === 'php_fatal' ? data.code === 'success' : false;

				stopSecuring(success);

				if (success) {
					setTimeout(() => openConnected(''), reduceMotion ? 0 : 900);
					return;
				}

				connectSubmit.disabled = false;

				if (failure && failure.type !== 'php_fatal') {
					showIn(connectError, failureBox(failure));
					return;
				}

				renderConnectError(data.code, data.critical_error);
			})();
		}
	}

	/* Change key, from the connected page */
	const changeKey = $('.js-wpu-change-key', root);
	if (changeKey && keyFormApi) {
		changeKey.addEventListener('click', () => {
			const masked = $('.js-wpu-key-masked', root);
			const panel = $('.js-wpu-change-key-form', root);
			masked.classList.add('hidden');
			panel.classList.remove('hidden');
			changeKey.setAttribute('aria-expanded', 'true');
			keyFormApi.focus();
		});
	}

	/* Sign-up */
	const registerForm = $('.js-wpu-register-form', root);
	if (registerForm) {
		const registerSubmit = $('.js-wpu-register-submit', registerForm);
		const registerError = $('.js-wpu-register-error', registerForm);

		registerForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			clearIn(registerError);
			setButtonBusy(registerSubmit, true);

			const { json, failure } = await post(new FormData(registerForm));

			setButtonBusy(registerSubmit, false);
			registerSubmit.disabled = false;

			if (failure) {
				showIn(registerError, failureBox(failure));
				return;
			}

			const { success: accepted = true, data: { code, success = true } = {} } = json;

			if (!accepted || !success) {
				switch (code) {
					case 'not_authorized':
					case 'network_admin_required':
						openRightsError(code, 'register');
						break;
					case 'not_available':
						openDialog({
							tone: 'error',
							title: i18n.not_available_title,
							text: i18n.not_available_text,
							go: { label: i18n.login_for_key, href: cfg.appUrl + '/login', onClick: closeDialog },
							alt: keyFormApi ? { label: i18n.use_api_key, onClick: () => setTimeout(revealKeyForm, 160) } : null,
						});
						break;
					case 'rate_limited':
					case 'disposable_email':
					case 'invalid_base_url':
						showIn(registerError, box('danger', i18n.request_failed_title, '<p>' + escapeHtml(i18n['register_' + code]) + '</p>'));
						break;
					default:
						showIn(registerError, box('danger', i18n.request_failed_title, '<p>' + escapeHtml(i18n.register_error_generic) + '</p>'));
						break;
				}
				return;
			}

			registerSubmit.disabled = true;
			openConnected('');
		});
	}

	/* Switches: same actions as before, saved once the change is confirmed */
	$$('.js-wpu-switch', root).forEach((toggle) => {
		const status = toggle.parentNode.querySelector('.js-wpu-switch-status');
		let statusTimer = null;

		async function save(wasOn) {
			if (toggle.getAttribute('aria-busy') === 'true') {
				return;
			}
			const action = wasOn ? toggle.getAttribute('data-off-action') : toggle.getAttribute('data-on-action');
			toggle.setAttribute('aria-checked', wasOn ? 'false' : 'true');
			toggle.setAttribute('aria-busy', 'true');

			const body = new FormData();
			body.append('action', action);
			body.append('_wpnonce', document.getElementById(action).value);

			const { json, failure } = await post(body);
			toggle.removeAttribute('aria-busy');

			if (failure || !json || json.success === false) {
				toggle.setAttribute('aria-checked', wasOn ? 'true' : 'false');
				toast(i18n.save_failed, 'error');
				return;
			}
			toast(i18n.saved);
			if (status) {
				status.classList.add('is-visible');
				clearTimeout(statusTimer);
				statusTimer = setTimeout(() => status.classList.remove('is-visible'), 4000);
			}
		}

		toggle.addEventListener('click', () => {
			if (toggle.getAttribute('aria-busy') === 'true') {
				return;
			}
			const wasOn = toggle.getAttribute('aria-checked') === 'true';
			const prefix = wasOn ? 'data-confirm-off-' : 'data-confirm-on-';
			toggle.focus();
			openDialog({
				tone: wasOn ? 'warning' : 'success',
				title: toggle.getAttribute(prefix + 'title'),
				text: toggle.getAttribute(prefix + 'text'),
				go: {
					label: toggle.getAttribute(prefix + 'label'),
					onClick: () => {
						closeDialog();
						save(wasOn);
					},
				},
				alt: { label: i18n.cancel },
			});
		});
	});

	/* Local site: override and back */
	[['.js-wpu-local-override', 'wp_umbrella_local_override'], ['.js-wpu-local-reset', 'wp_umbrella_local_override_reset']].forEach(([selector, action]) => {
		const button = $(selector, root);
		const nonce = document.getElementById(action);
		if (!button || !nonce) {
			return;
		}
		const localMessage = $('.js-wpu-local-message', button.parentNode);
		button.addEventListener('click', async () => {
			button.disabled = true;
			localMessage.textContent = '';
			const body = new FormData();
			body.append('action', action);
			body.append('_wpnonce', nonce.value);
			const { json, failure } = await post(body);
			if (failure) {
				button.disabled = false;
				localMessage.innerHTML = wpUmbrellaAjaxFailureHtml(failure);
				return;
			}
			if (!json || json.success === false) {
				button.disabled = false;
				const code = json?.data?.code;
				if (code === 'not_authorized' || code === 'network_admin_required') {
					openRightsError(code, 'validate');
				} else {
					localMessage.textContent = i18n.save_failed;
				}
				return;
			}
			reload();
		});
	});

	/* Product screens slider */
	const slider = $('.js-wpu-slider', root);
	if (slider) {
		const tabs = $$('.js-wpu-slide-tab', slider);
		const slides = $$('.js-wpu-slide', slider);
		const segments = $$('.js-wpu-slide-seg', slider);
		const caption = $('.js-wpu-slide-caption', slider);
		const count = $('.js-wpu-slide-count', slider);
		const RESUME_AFTER = 8000;
		let current = 0;
		let resumeTimer = null;

		const go = (index) => {
			current = (index + slides.length) % slides.length;
			slides.forEach((slide, k) => {
				slide.classList.toggle('opacity-0', k !== current);
				slide.setAttribute('aria-hidden', k !== current ? 'true' : 'false');
			});
			tabs.forEach((tab, k) => {
				const on = k === current;
				tab.setAttribute('aria-selected', on ? 'true' : 'false');
				tab.setAttribute('tabindex', on ? '0' : '-1');
				tab.classList.toggle('bg-white', on);
				tab.classList.toggle('bg-transparent', !on);
				tab.classList.toggle('text-ds-primary-700', on);
				tab.classList.toggle('ring-1', on);
				tab.classList.toggle('ring-ds-primary-300', on);
				tab.classList.toggle('text-ds-neutral-700', !on);
			});
			segments.forEach((segment, k) => {
				segment.classList.toggle('is-done', k < current);
				segment.classList.remove('is-active');
			});
			const fill = $('.wpu-slide-fill', segments[current]);
			fill.style.animation = 'none';
			void fill.offsetWidth;
			fill.style.animation = '';
			segments[current].classList.add('is-active');
			caption.textContent = tabs[current].getAttribute('data-caption');
			count.textContent = (current + 1) + ' / ' + slides.length;
		};

		const manual = (index) => {
			slider.classList.add('is-stopped');
			go(index);
			clearTimeout(resumeTimer);
			if (!reduceMotion) {
				resumeTimer = setTimeout(() => {
					slider.classList.remove('is-stopped');
					go(current);
				}, RESUME_AFTER);
			}
		};

		segments.forEach((segment, k) => {
			$('.wpu-slide-fill', segment).addEventListener('animationend', () => {
				if (!reduceMotion && k === current && !slider.classList.contains('is-stopped')) {
					go(current + 1);
				}
			});
		});
		tabs.forEach((tab, k) => {
			tab.addEventListener('click', () => manual(k));
			tab.addEventListener('keydown', (event) => {
				if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
					event.preventDefault();
					manual(current + (event.key === 'ArrowRight' ? 1 : -1));
					tabs[current].focus();
				}
			});
		});
		$('.js-wpu-slide-prev', slider).addEventListener('click', () => manual(current - 1));
		$('.js-wpu-slide-next', slider).addEventListener('click', () => manual(current + 1));
		slider.addEventListener('mouseenter', () => slider.classList.add('is-paused'));
		slider.addEventListener('mouseleave', () => slider.classList.remove('is-paused'));
		slider.addEventListener('focusin', () => slider.classList.add('is-paused'));
		slider.addEventListener('focusout', () => slider.classList.remove('is-paused'));
		if (reduceMotion) {
			slider.classList.add('is-stopped');
		}
		go(0);
	}
})();
