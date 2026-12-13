(() => {
	const { endpoint, action, name, nonce } = window.jlcConfig;
	const { __ } = wp.i18n;
	const icon = (path) =>
		'<svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="' +
		path +
		'"/></svg>';
	const label = (key) => 'Visitor ' + key.slice(0, 5).toUpperCase();
	const time = (sent) =>
		new Date(sent * 1000).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
	const element = (tag, text) => {
		const el = document.createElement(tag);
		el.textContent = text;
		return el;
	};

	function mount(root, setEnabled) {
		const owner = Boolean(setEnabled);
		const get = (selector) => root.querySelector(selector);
		let thread = '',
			token,
			timer,
			controller,
			stopped = false,
			pending = false;
		let lastLog,
			lastList,
			failures = 0,
			currentThreads = [];
		const drafts = new Map();
		const attempts = new Map();
		root.innerHTML = `
            <div class="jlc-layout">
                ${owner ? '<nav aria-label="Conversations"></nav>' : ''}
                <section>
                    <header class="agents-manager-chat-header">
                        <strong class="agents-manager-chat-header__title"></strong>
                        ${
													owner
														? '<select aria-label="Conversation"></select>'
														: '<button aria-label="Close chat">' +
														  icon('M6 6l12 12M6 18L18 6') +
														  '</button>'
												}
                    </header>
                    <div class="jlc-log" role="log" aria-label="Messages"></div>
                    <div class="jlc-status" role="status"></div>
                    <form hidden>
                        <textarea rows="2" maxlength="1000" aria-label="Message" placeholder="Write a message…"></textarea>
                        <button aria-label="Send message" disabled>${icon(
													'M12 19V5M5 12l7-7 7 7'
												)}</button>
                    </form>
                </section>
            </div>`;
		const log = get('.jlc-log'),
			title = get('strong'),
			status = get('.jlc-status');
		const form = get('form'),
			input = get('textarea'),
			send = get('form button');
		const select = get('select'),
			nav = get('nav');
		title.textContent = owner ? __( 'Conversations', 'jetpack-forms' ) : name;
		if (!owner) {
			get('header button').onclick = close;
			try {
				token = sessionStorage.getItem('jlc-session-v2');
			} catch {
				status.textContent = __( 'Allow session storage to start a chat.', 'jetpack-forms' );
				return;
			}
		}

		function choose(key) {
			if (pending || thread === key) return;
			drafts.set(thread, input.value);
			thread = key;
			input.value = drafts.get(key) || '';
			log.replaceChildren();
			renderList(currentThreads);
			lastLog = lastList = null;
			title.textContent = label(thread);
			form.hidden = true;
			request();
		}

		function renderList(threads) {
			currentThreads = threads;
			const signature = thread + JSON.stringify(threads);
			if (lastList === signature) return;
			lastList = signature;
			nav.replaceChildren(element('h2', __( 'Conversations', 'jetpack-forms' )));
			select.replaceChildren();
			select.hidden = !threads.length;
			for (const row of threads) {
				const button = document.createElement('button');
				button.setAttribute('aria-pressed', String(thread === row.thread));
				button.append(
					element('time', time(row.sent)),
					element('b', label(row.thread)),
					element('span', (+row.owner ? 'You: ' : '') + row.body)
				);
				const waiting = !+row.owner && row.thread !== thread;
				if (waiting) {
					button.dataset.waiting = 'true';
					button.setAttribute('aria-label', label(row.thread) + ' awaiting reply');
				}
				button.onclick = () => choose(row.thread);
				nav.append(button);
				select.add(
					new Option(
						label(row.thread) + (waiting ? ' · Awaiting reply' : ''),
						row.thread,
						false,
						thread === row.thread
					)
				);
			}
			select.onchange = () => choose(select.value);
		}

		function render(data) {
			if (owner) {
				setEnabled(data.enabled);
				if (!data.enabled) {
					drafts.clear();
					input.value = '';
				}
				thread = data.thread || '';
				title.textContent = thread ? label(thread) : __( 'Live Chat', 'jetpack-forms' );
				renderList(data.threads || []);
			}
			const messages = data.messages || [];
			form.hidden = !data.enabled || (owner && !thread);
			const signature = thread + data.enabled + JSON.stringify(messages);
			if (lastLog === signature) return;
			const follow = log.scrollHeight - log.scrollTop - log.clientHeight < 60 || !lastLog;
			lastLog = signature;
			log.replaceChildren();
			if (!messages.length) {
				const empty = element('div', '');
				empty.className = 'jlc-empty';
				empty.append(
					element(
						'b',
						!data.enabled ? __( 'Chat is off', 'jetpack-forms' ) : owner ? __( 'No conversations yet', 'jetpack-forms' ) : __( 'How can we help?', 'jetpack-forms' )
					),
					element(
						'p',
						!data.enabled
							? owner
								? __( 'Enable chat to show the chat button on your site.', 'jetpack-forms' )
								: __( 'This site has paused live chat.', 'jetpack-forms' )
							: owner
							? __( 'When a visitor sends a message, you can reply here.', 'jetpack-forms' )
							: __( 'Send a message to the site owner. Keep this tab open for their reply.', 'jetpack-forms' )
					)
				);
				log.append(empty);
			}
			for (const msg of messages) {
				const mine = Boolean(+msg.owner) === owner;
				const row = element('div', '');
				row.className = mine ? 'jlc-mine' : 'jlc-other';
				row.append(
					element('p', msg.body),
					element('small', (mine ? __( 'You', 'jetpack-forms' ) : owner ? label(thread) : name) + ' · ' + time(msg.sent))
				);
				log.append(row);
			}
			if (follow || pending) log.scrollTop = log.scrollHeight;
		}

		async function request(op = 'read') {
			if (stopped || pending) return;
			if (!owner && !token && op === 'read') op = 'start';
			clearTimeout(timer);
			controller?.abort();
			const active = (controller = new AbortController());
			pending = op !== 'read';
			input.readOnly = pending;
			if (select) select.disabled = pending;
			send.disabled = pending || !input.value.trim();
			const fields = owner ? { mode: 'owner', thread, nonce } : { mode: 'visitor', token };
			if (op === 'send') {
				const attempted = attempts.get(thread);
				const messageId = attempted?.body === input.value ? attempted.id : crypto.randomUUID();
				attempts.set(thread, { body: input.value, id: messageId });
				fields.body = input.value;
				fields.message_id = messageId;
			}
			const timeout = setTimeout(() => active.abort(), 10000);
			try {
				const response = await fetch(endpoint, {
					method: 'POST',
					credentials: owner ? 'same-origin' : 'omit',
					headers: { 'X-JLC': '1' },
					signal: active.signal,
					body: new URLSearchParams({ action, op, ...fields }),
				});
				const data = await response.json();
				if (active !== controller || stopped) return;
				if (!response.ok || typeof data.enabled !== 'boolean') {
					if (response.status === 403) {
						if (data.expired && !owner) {
							token = null;
							sessionStorage.removeItem('jlc-session-v2');
						}
						attempts.clear();
						log.replaceChildren();
						drafts.clear();
						currentThreads = [];
						input.value = '';
						nav?.replaceChildren();
						select?.replaceChildren();
						form.hidden = true;
						lastLog = lastList = null;
						title.textContent = __( 'Live Chat', 'jetpack-forms' );
					}
					if (response.status === 403) status.dataset.retry = '1';
					status.textContent = data.error || __( 'Refresh to reconnect.', 'jetpack-forms' );
					failures++;
				} else {
					if (op !== 'read' || status.dataset.retry) status.textContent = '';
					delete status.dataset.retry;
					failures = 0;
					if (data.token && !owner) {
						token = data.token;
						sessionStorage.setItem('jlc-session-v2', token);
					}
					if (op === 'send') {
						input.value = '';
						drafts.delete(thread);
						attempts.delete(thread);
					}
					render(data);
				}
			} catch {
				if (active !== controller || stopped) return;
				failures++;
				status.dataset.retry = '1';
				status.textContent =
					op === 'send' ? __( 'Send unconfirmed. Check the thread before retrying.', 'jetpack-forms' ) : __( 'Reconnecting…', 'jetpack-forms' );
			} finally {
				clearTimeout(timeout);
				if (!stopped && active === controller) {
					pending = input.readOnly = false;
					if (select) select.disabled = false;
					send.disabled = !input.value.trim();
					const interval = document.hidden ? 8000 : 1800;
					timer = setTimeout(request, Math.min(15000, interval * 2 ** failures));
				}
			}
		}
		input.oninput = () => {
			send.disabled = pending || !input.value.trim();
			status.textContent = '';
		};
		input.onkeydown = (event) => {
			if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
				event.preventDefault();
				if (!send.disabled) form.requestSubmit();
			}
		};
		form.onsubmit = (event) => {
			event.preventDefault();
			if (!send.disabled) request('send');
			input.focus();
		};
		request();
		return {
			toggle: (enabled) => request(enabled ? 'on' : 'off'),
			destroy() {
				stopped = true;
				clearTimeout(timer);
				controller?.abort();
				root.replaceChildren();
			},
		};
	}
	if (nonce) {
		window.jlcMount = mount;
		return;
	}
	const dock = element('div', '');
	dock.className = 'jlc agents-manager-chat--docked';
	dock.innerHTML =
		'<button class="agents-manager-sidebar-fab" aria-label="Open chat" aria-expanded="false">' +
		icon('M4 4h16v12H10l-5 4v-4H4z M8 9h8 M8 12h5') +
		'</button><aside hidden aria-label="Live chat"></aside>';
	document.body.append(dock);
	const launcher = dock.querySelector('button'),
		panel = dock.querySelector('aside');
	let chat;
	function close() {
		chat?.destroy();
		panel.hidden = true;
		launcher.hidden = false;
		launcher.setAttribute('aria-expanded', 'false');
		launcher.focus();
		if (chat) sessionStorage.removeItem('jlc-open');
	}
	launcher.onclick = () => {
		launcher.hidden = true;
		launcher.setAttribute('aria-expanded', 'true');
		panel.hidden = false;
		chat = mount(panel);
		if (chat) {
			sessionStorage.setItem('jlc-open', '1');
			panel.querySelector('header button').focus();
		}
	};
	panel.onkeydown = (e) => {
		if (e.key === 'Escape') close();
	};
	try {
		if (sessionStorage.getItem('jlc-open')) launcher.click();
	} catch {}
})();
