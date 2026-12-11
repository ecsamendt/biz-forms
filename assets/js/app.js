/*
 * Licencias de Negocio — browser app.
 *
 * SECURITY RULES (see README.md):
 *  - Answers live ONLY in the `answers` object below, in this page's memory.
 *  - Never send answers to the server, and never write them to localStorage,
 *    sessionStorage, cookies, IndexedDB or the URL.
 *  - Never log answers (console, error reports) and never put them in errors.
 *  - Render pack text with textContent only (never innerHTML).
 */
(function () {
	'use strict';

	var cfg = window.BIZFORMS;
	var root = document.getElementById('bizforms-app');
	if (!cfg || !root) {
		return;
	}

	// ---------------------------------------------------------------- state
	var lang = cfg.lang === 'en' ? 'en' : 'es';
	var states = []; // Every state, with `available` = has a data pack.
	var pack = null; // The selected state's data pack.
	var answers = {}; // Intake answers. In memory only. See SECURITY RULES above.
	var formAnswers = {}; // filing id -> { field id: value }. In memory only.
	var shared = {}; // Values reused between forms in this visit (name, address). In memory only.
	var downloads = {}; // filing id -> { form: blob URL, instructions: blob URL }. In memory only.
	var history = []; // Screen stack for the back button.
	var screen = null;

	// ---------------------------------------------------------------- UI strings
	var STR = {
		es: {
			title: 'Licencias de Negocio',
			langSwitch: 'English',
			loading: 'Cargando…',
			loadError: 'No pudimos cargar la información. Revise su conexión y recargue la página.',
			back: 'Atrás',
			next: 'Siguiente',
			start: 'Empezar',
			ackTitle: 'Antes de empezar',
			ackIntro: 'Esta herramienta gratuita le dice qué registros necesita su negocio y le explica cada formulario en español. Al final, usted recibe el formulario en inglés, listo para presentar.',
			ackPoints: [
				'Esto no es asesoría legal ni de impuestos.',
				'No somos una agencia del gobierno ni trabajamos para una.',
				'Usted paga las tarifas directamente a la agencia.',
				'Usted revisa, firma y presenta sus documentos.',
				'No guardamos sus respuestas. Si sale de esta página o la recarga, se borran.'
			],
			ackCheck: 'Entiendo y acepto.',
			ackNeeded: 'Marque la casilla para continuar.',
			typeTitle: '¿Cómo es dueño de su negocio?',
			typeBrief: 'Elija la opción que describe su negocio hoy.',
			choose: 'Elija una opción para continuar.',
			selectPlaceholder: 'Elija una opción',
			stateTitle: '¿En qué estado está su negocio?',
			stateBrief: 'Los registros cambian según el estado, el condado y la ciudad donde está su negocio.',
			stateSoon: ' (próximamente)',
			noPackTitle: 'Todavía no cubrimos este estado',
			noPackText: 'Estamos agregando más estados. Mientras tanto, la Administración de Pequeños Negocios (SBA) explica en su sitio qué registros pide cada estado.',
			sbaLink: 'Guía de la SBA: licencias y permisos (en inglés)',
			countyTitle: '¿En qué condado está su negocio?',
			countyBrief: 'Es el condado donde está su local o la dirección principal del negocio. Si trabaja desde su casa, es el condado donde vive.',
			cityStatusTitle: '¿Su negocio está dentro de los límites de una ciudad?',
			cityStatusBrief: 'Si su dirección está dentro de una ciudad, la licencia de negocio la da la ciudad. Si está fuera de una ciudad (un área no incorporada), la da el condado.',
			cityIn: 'Sí, está dentro de una ciudad',
			cityOut: 'No, está fuera de una ciudad',
			cityUnsure: 'No estoy seguro',
			cityUnsureBrief: 'Puede revisarlo en la oficina del condado o en el sitio de su ciudad.',
			cityTitle: '¿En qué ciudad está su negocio?',
			cityOther: 'Mi ciudad no aparece en la lista',
			unsupportedTitle: 'Todavía no cubrimos este tipo de negocio',
			checklistTitle: 'Los registros que su negocio probablemente necesita',
			checklistIntro: function (place) { return 'Según sus respuestas, estos son los registros generales para su negocio en ' + place + '.'; },
			checklistNone: 'Según sus respuestas, no encontramos registros generales. Revise sus respuestas o busque en el sitio de permisos de su estado.',
			countyName: function (name) { return 'Condado de ' + name; },
			fee: 'Costo',
			deadline: 'Plazo',
			agency: 'Agencia',
			office: 'Dónde se presenta',
			officeCounty: function (name) { return 'La oficina del Condado de ' + name + '. Todavía no tenemos su enlace en esta herramienta.'; },
			officeCity: 'La oficina de licencias de negocio de su ciudad. Todavía no tenemos su enlace en esta herramienta.',
			officeUnsure: 'Su ciudad, o el condado si su negocio está fuera de una ciudad.',
			soon: 'Formulario guiado: próximamente',
			officialPage: 'Página oficial con los detalles',
			formStart: 'Llenar el formulario',
			formUnavailable: 'El formulario todavía no está disponible aquí. Intente más tarde.',
			formWhat: '¿Qué es?',
			formAfterIntro: 'Qué pasa después',
			formNeed: 'Tenga a la mano',
			formNoSave: 'Sus respuestas no se guardan. Si sale de esta página, tendrá que empezar otra vez.',
			formBegin: 'Comenzar',
			stepOfForm: function (n, total) { return 'Paso ' + n + ' de ' + total; },
			more: 'Más información',
			officialText: 'Texto del formulario oficial (en inglés)',
			meaning: 'Qué significa',
			example: 'Ejemplo',
			optional: '(opcional)',
			errRequired: 'Este dato es obligatorio.',
			errSsn: 'Escriba los 9 números, por ejemplo 123-45-6789.',
			errEin: 'Escriba los 9 números del EIN, por ejemplo 12-3456789.',
			errZip: 'Escriba el código postal de 5 números.',
			errPhone: 'Escriba los 10 números del teléfono, con el código de área.',
			errDate: 'Escriba una fecha completa.',
			errFuture: 'La fecha no puede ser en el futuro.',
			errState: 'Escriba las 2 letras del estado, por ejemplo CA.',
			errNumber: 'Escriba un número entero, por ejemplo 0 o 3.',
			errEmail: 'Revise el correo electrónico.',
			errChars: 'Use letras, números y signos comunes. Los acentos y la ñ están bien.',
			errTooLong: function (n) { return 'Es demasiado largo para el formulario. Use ' + n + ' caracteres o menos.'; },
			reviewTitle: 'Revise antes de crear el formulario',
			reviewIntro: 'Así aparecerá cada dato en el formulario oficial, en inglés. Si algo no está bien, toque "Cambiar".',
			reviewAnswers: 'Sus respuestas',
			reviewForm: 'Lo que dirá el formulario',
			change: 'Cambiar',
			checked: 'Marcado ☒',
			blank: '(en blanco)',
			generate: 'Crear el formulario PDF',
			generating: 'Creando su formulario…',
			errGenerate: 'No pudimos crear el formulario. Intente de nuevo. Si vuelve a pasar, use "Reportar un problema".',
			errTemplate: 'El formulario oficial cambió y no pudimos llenarlo. Avísenos con "Reportar un problema" para corregirlo.',
			doneTitle: 'Su formulario está listo',
			doneIntro: 'El formulario se descargó en su teléfono o computadora. Ábralo y revíselo antes de firmarlo.',
			downloadForm: 'Descargar el formulario otra vez',
			downloadInstructions: 'Descargar las instrucciones (en español)',
			afterTitle: 'Qué hacer ahora',
			printHelp: 'Para imprimir desde el teléfono, abra el PDF y busque la opción "Compartir" y luego "Imprimir". También puede enviar el PDF a una tienda de copias o imprenta.',
			deleteReminder: 'Cuando ya haya presentado el formulario, borre el PDF de su teléfono o computadora. Tiene sus datos personales.',
			backToList: 'Volver a la lista de registros',
			instructionsTitle: 'Instrucciones',
			instructionsFor: function (name) { return 'Para: ' + name; },
			sheetStart: 'Preparar la hoja para copiar',
			sheetGenerate: 'Crear la hoja para copiar',
			sheetReviewIntro: 'Este trámite se hace en el sitio de internet de la agencia, en inglés. La hoja le dice qué escribir en cada pantalla, en el mismo orden. Si algo no está bien, toque "Cambiar".',
			sheetPreview: 'Lo que escribirá en el sitio de la agencia',
			sheetTitle: 'Hoja para copiar',
			sheetHow: 'Abra el sitio de la agencia. En cada pantalla, busque el texto en inglés (en negrita) y escriba lo que aparece debajo. Si algo dice "Escríbalo usted", es un dato privado que no ponemos en esta hoja.',
			sheetDoneTitle: 'Su hoja para copiar está lista',
			sheetDoneIntro: 'Abra el sitio de la agencia y copie cada dato en el orden de la hoja. Puede usar esta pantalla o el PDF que se descargó.',
			openPortal: 'Abrir el sitio de la agencia',
			downloadSheet: 'Descargar la hoja otra vez',
			typeYourself: 'Escríbalo usted (no lo ponemos en esta hoja)',
			sheetUnverified: 'El sitio de la agencia puede mostrar las pantallas en otro orden o con otros nombres. Busque cada dato por su nombre en inglés.',
			sheetUnverifiedPaper: 'El formulario de su oficina puede tener otro orden u otros nombres. Busque cada dato por su nombre en inglés.',
			sheetReviewIntroPaper: 'Este trámite usa un formulario de la agencia, en inglés. La hoja le dice qué escribir en cada parte, en el mismo orden. Si algo no está bien, toque "Cambiar".',
			sheetPreviewPaper: 'Lo que escribirá en el formulario de la agencia',
			sheetHowPaper: 'Consiga el formulario de la agencia. En cada parte, busque el texto en inglés (en negrita) y escriba lo que aparece debajo. Si algo dice "Escríbalo usted", es un dato privado que no ponemos en esta hoja.',
			sheetDoneIntroPaper: 'Consiga el formulario de la agencia y copie cada dato en el orden de la hoja. Puede usar esta pantalla o el PDF que se descargó.',
			openPortalPaper: 'Abrir la página de la agencia',
			report: 'Reportar un problema con este formulario',
			reportTitle: 'Reportar un problema',
			reportHelp: 'Describa el problema. No escriba sus datos personales ni sus respuestas.',
			reportSend: 'Enviar',
			reportCancel: 'Cancelar',
			reportThanks: 'Gracias. Recibimos su reporte.',
			reportError: 'No pudimos enviar su reporte. Intente de nuevo.',
			stepOf: function (n, t) { return 'Pregunta ' + n + ' de ' + t; },
			restart: 'Empezar de nuevo',
			leaveWarning: 'Si sale de esta página, se borrarán sus respuestas.'
		},
		en: {
			title: 'Business Licenses',
			langSwitch: 'Español',
			loading: 'Loading…',
			loadError: 'We could not load the information. Check your connection and reload the page.',
			back: 'Back',
			next: 'Next',
			start: 'Start',
			ackTitle: 'Before you start',
			ackIntro: 'This free tool tells you which registrations your business needs and explains each form in Spanish. At the end you get the form in English, ready to file.',
			ackPoints: [
				'This is not legal or tax advice.',
				'We are not a government agency and are not affiliated with one.',
				'You pay fees directly to the agency.',
				'You review, sign and file your documents.',
				'We do not save your answers. If you leave or reload this page, they are erased.'
			],
			ackCheck: 'I understand and agree.',
			ackNeeded: 'Tick the box to continue.',
			typeTitle: 'How do you own your business?',
			typeBrief: 'Choose the option that describes your business today.',
			choose: 'Choose an option to continue.',
			selectPlaceholder: 'Choose an option',
			stateTitle: 'Which state is your business in?',
			stateBrief: 'Registrations depend on the state, county and city where your business is.',
			stateSoon: ' (coming soon)',
			noPackTitle: 'We do not cover this state yet',
			noPackText: 'We are adding more states. Meanwhile, the Small Business Administration (SBA) explains on its site which registrations each state requires.',
			sbaLink: 'SBA guide: licenses and permits',
			countyTitle: 'Which county is your business in?',
			countyBrief: 'The county where your shop or main business address is. If you work from home, it is the county where you live.',
			cityStatusTitle: 'Is your business inside city limits?',
			cityStatusBrief: 'If your address is inside a city, the city issues the business license. If it is outside any city (an unincorporated area), the county does.',
			cityIn: 'Yes, it is inside a city',
			cityOut: 'No, it is outside any city',
			cityUnsure: 'I am not sure',
			cityUnsureBrief: 'You can check with the county office or on your city\'s website.',
			cityTitle: 'Which city is your business in?',
			cityOther: 'My city is not listed',
			unsupportedTitle: 'We do not cover this kind of business yet',
			checklistTitle: 'Registrations your business probably needs',
			checklistIntro: function (place) { return 'Based on your answers, these are the general registrations for your business in ' + place + '.'; },
			checklistNone: 'Based on your answers, we found no general registrations. Review your answers or check your state\'s permit website.',
			countyName: function (name) { return name + ' County'; },
			fee: 'Cost',
			deadline: 'Deadline',
			agency: 'Agency',
			office: 'Where to file',
			officeCounty: function (name) { return 'The ' + name + ' County office. We do not have its link in this tool yet.'; },
			officeCity: 'Your city\'s business license office. We do not have its link in this tool yet.',
			officeUnsure: 'Your city, or the county if your business is outside city limits.',
			soon: 'Guided form: coming soon',
			officialPage: 'Official page with the details',
			formStart: 'Fill in the form',
			formUnavailable: 'This form is not available here yet. Please try again later.',
			formWhat: 'What is it?',
			formAfterIntro: 'What happens next',
			formNeed: 'Have these ready',
			formNoSave: 'Your answers are not saved. If you leave this page, you will have to start again.',
			formBegin: 'Begin',
			stepOfForm: function (n, total) { return 'Step ' + n + ' of ' + total; },
			more: 'More information',
			officialText: 'Text on the official form',
			meaning: 'What it means',
			example: 'Example',
			optional: '(optional)',
			errRequired: 'This is required.',
			errSsn: 'Enter all 9 digits, for example 123-45-6789.',
			errEin: 'Enter all 9 digits of the EIN, for example 12-3456789.',
			errZip: 'Enter the 5-digit ZIP code.',
			errPhone: 'Enter all 10 digits, including the area code.',
			errDate: 'Enter a complete date.',
			errFuture: 'The date cannot be in the future.',
			errState: 'Enter the 2-letter state code, for example CA.',
			errNumber: 'Enter a whole number, for example 0 or 3.',
			errEmail: 'Check the email address.',
			errChars: 'Use letters, numbers and common punctuation. Accents and ñ are fine.',
			errTooLong: function (n) { return 'This is too long for the form. Use ' + n + ' characters or fewer.'; },
			reviewTitle: 'Review before creating the form',
			reviewIntro: 'This is how each answer will appear on the official English form. If something is wrong, tap "Change".',
			reviewAnswers: 'Your answers',
			reviewForm: 'What the form will say',
			change: 'Change',
			checked: 'Checked ☒',
			blank: '(blank)',
			generate: 'Create the PDF form',
			generating: 'Creating your form…',
			errGenerate: 'We could not create the form. Please try again. If it happens again, use "Report a problem".',
			errTemplate: 'The official form has changed and we could not fill it in. Please tell us with "Report a problem" so we can fix it.',
			doneTitle: 'Your form is ready',
			doneIntro: 'The form was downloaded to your phone or computer. Open it and check it before you sign.',
			downloadForm: 'Download the form again',
			downloadInstructions: 'Download the instructions',
			afterTitle: 'What to do now',
			printHelp: 'To print from a phone, open the PDF, tap "Share" and then "Print". You can also send the PDF to a copy or print shop.',
			deleteReminder: 'Once you have filed the form, delete the PDF from your phone or computer. It contains your personal information.',
			backToList: 'Back to the list of registrations',
			instructionsTitle: 'Instructions',
			instructionsFor: function (name) { return 'For: ' + name; },
			sheetStart: 'Prepare the copy sheet',
			sheetGenerate: 'Create the copy sheet',
			sheetReviewIntro: 'This filing is done on the agency\'s website, in English. The sheet tells you what to type on each screen, in the same order. If something is wrong, tap "Change".',
			sheetPreview: 'What you will type on the agency\'s website',
			sheetTitle: 'Copy sheet',
			sheetHow: 'Open the agency\'s website. On each screen, find the English text (in bold) and type what appears below it. Where it says "Type it yourself", it is private information we do not put on this sheet.',
			sheetDoneTitle: 'Your copy sheet is ready',
			sheetDoneIntro: 'Open the agency\'s website and copy each item in the order of the sheet. You can use this screen or the PDF that was downloaded.',
			openPortal: 'Open the agency\'s website',
			downloadSheet: 'Download the sheet again',
			typeYourself: 'Type it yourself (we do not put it on this sheet)',
			sheetUnverified: 'The agency\'s website may show its screens in a different order or with different names. Look for each item by its English name.',
			sheetUnverifiedPaper: 'Your office\'s form may use a different order or different names. Look for each item by its English name.',
			sheetReviewIntroPaper: 'This filing uses the agency\'s form, in English. The sheet tells you what to write in each part, in the same order. If something is wrong, tap "Change".',
			sheetPreviewPaper: 'What you will write on the agency\'s form',
			sheetHowPaper: 'Get the agency\'s form. In each part, find the English text (in bold) and write what appears below it. Where it says "Type it yourself", it is private information we do not put on this sheet.',
			sheetDoneIntroPaper: 'Get the agency\'s form and copy each item in the order of the sheet. You can use this screen or the PDF that was downloaded.',
			openPortalPaper: 'Open the agency\'s page',
			report: 'Report a problem with this form',
			reportTitle: 'Report a problem',
			reportHelp: 'Describe the problem. Do not include personal details or your answers.',
			reportSend: 'Send',
			reportCancel: 'Cancel',
			reportThanks: 'Thank you. We received your report.',
			reportError: 'We could not send your report. Please try again.',
			stepOf: function (n, t) { return 'Question ' + n + ' of ' + t; },
			restart: 'Start over',
			leaveWarning: 'If you leave this page, your answers will be erased.'
		}
	};

	function t(key) {
		return STR[lang][key];
	}

	/** Pick the current language from a pack {es, en} object. */
	function tx(obj) {
		if (!obj) {
			return '';
		}
		if (typeof obj === 'string') {
			return obj; // Proper names (counties, cities) are the same in both languages.
		}
		return obj[lang] || obj.es || obj.en || '';
	}

	// ---------------------------------------------------------------- DOM helpers
	/**
	 * el('p', {class: 'x'}, 'text', childNode, ...). Strings become text nodes,
	 * so pack content can never inject markup.
	 */
	function el(tag, attrs) {
		var node = document.createElement(tag);
		var a = attrs || {};
		Object.keys(a).forEach(function (k) {
			var v = a[k];
			if (v === null || v === undefined || v === false) {
				return;
			}
			if (k === 'onclick' || k === 'onchange' || k === 'onsubmit') {
				node.addEventListener(k.slice(2), v);
			} else if (k === 'text') {
				node.textContent = v;
			} else {
				node.setAttribute(k, v === true ? '' : String(v));
			}
		});
		for (var i = 2; i < arguments.length; i++) {
			append(node, arguments[i]);
		}
		return node;
	}

	function append(node, child) {
		if (child === null || child === undefined || child === false) {
			return;
		}
		if (Array.isArray(child)) {
			child.forEach(function (c) { append(node, c); });
		} else if (typeof child === 'string') {
			node.appendChild(document.createTextNode(child));
		} else {
			node.appendChild(child);
		}
	}

	function safeUrl(url) {
		return /^https:\/\//i.test(url || '') ? url : null;
	}

	function extLink(url, label) {
		var href = safeUrl(url);
		if (!href) {
			return null;
		}
		return el('a', { href: href, target: '_blank', rel: 'noopener noreferrer' }, label);
	}

	// ---------------------------------------------------------------- server
	function api(path, opts) {
		var o = opts || {};
		return fetch(cfg.rest + path, {
			method: o.method || 'GET',
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': cfg.nonce,
				'Content-Type': 'application/json'
			},
			body: o.body ? JSON.stringify(o.body) : undefined
		}).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (data) {
				if (!res.ok) {
					var err = new Error('HTTP ' + res.status);
					err.status = res.status;
					err.serverMessage = data && data.message;
					throw err;
				}
				return data;
			});
		});
	}

	/** Counts only: event name, filing id, step id. Never answers. Failures are ignored. */
	function track(event, filing, step) {
		api('events', { method: 'POST', body: { event: event, filing: filing, step: step || undefined } }).catch(function () {});
	}

	// ---------------------------------------------------------------- leaving the page
	function hasData() {
		return Object.keys(answers).length > 0 || Object.keys(formAnswers).length > 0 || Object.keys(shared).length > 0;
	}

	/** Forget everything the user typed, and release generated files. */
	function clearAll() {
		Object.keys(downloads).forEach(function (id) {
			Object.keys(downloads[id]).forEach(function (k) { URL.revokeObjectURL(downloads[id][k]); });
		});
		answers = {};
		formAnswers = {};
		shared = {};
		downloads = {};
	}

	window.addEventListener('beforeunload', function (e) {
		if (!hasData()) {
			return;
		}
		e.preventDefault();
		e.returnValue = t('leaveWarning');
		return t('leaveWarning');
	});

	// ---------------------------------------------------------------- layout
	function frame(content) {
		root.textContent = '';
		root.setAttribute('lang', lang);

		var header = el('div', { class: 'bizforms__header' },
			el('span', { class: 'bizforms__brand' }, t('title')),
			el('button', {
				type: 'button',
				class: 'bizforms__lang',
				lang: lang === 'es' ? 'en' : 'es',
				onclick: function () {
					lang = lang === 'es' ? 'en' : 'es';
					render();
				}
			}, t('langSwitch'))
		);

		var main = el('div', { class: 'bizforms__screen' }, content);
		var nav = null;
		if (history.length) {
			nav = el('div', { class: 'bizforms__nav' },
				el('button', { type: 'button', class: 'bizforms__button bizforms__button--secondary', onclick: goBack }, '← ' + t('back'))
			);
		}
		append(root, [header, main, nav]);

		// Move focus to the new heading so screen readers announce the screen.
		var h = root.querySelector('h2');
		if (h) {
			h.setAttribute('tabindex', '-1');
			h.focus({ preventScroll: false });
		}
	}

	function go(next) {
		if (screen) {
			history.push(screen);
		}
		screen = next;
		render();
		window.scrollTo(0, root.getBoundingClientRect().top + window.pageYOffset - 16);
	}

	function goBack() {
		screen = history.pop() || { name: 'ack' };
		render();
	}

	function render() {
		var s = screen || { name: 'ack' };
		switch (s.name) {
			case 'ack': return renderAck();
			case 'state': return renderState();
			case 'noPack': return renderNoPack();
			case 'county': return renderCounty();
			case 'cityStatus': return renderCityStatus();
			case 'city': return renderCity();
			case 'type': return renderType();
			case 'unsupported': return renderUnsupported(s.typeId);
			case 'question': return renderQuestion(s.index);
			case 'checklist': return renderChecklist();
			case 'formIntro': return renderFormIntro(s.filing);
			case 'formStep': return renderFormStep(s.filing, s.index);
			case 'review': return renderReview(s.filing);
			case 'done': return renderDone(s.filing);
			default: return renderAck();
		}
	}

	// ---------------------------------------------------------------- screens
	function renderAck() {
		var error = el('p', { class: 'bizforms__error', role: 'alert' });
		var box = el('input', { type: 'checkbox', id: 'bizforms-ack', autocomplete: 'off' });

		frame([
			el('h2', null, t('ackTitle')),
			el('p', null, t('ackIntro')),
			el('ul', { class: 'bizforms__points' }, t('ackPoints').map(function (p) { return el('li', null, p); })),
			el('div', { class: 'bizforms__check' }, box, el('label', { for: 'bizforms-ack' }, t('ackCheck'))),
			error,
			el('button', {
				type: 'button',
				class: 'bizforms__button',
				onclick: function () {
					if (!box.checked) {
						error.textContent = t('ackNeeded');
						box.focus();
						return;
					}
					api('ack', { method: 'POST' }).catch(function () {});
					track('started', 'intake');
					go({ name: 'state' });
				}
			}, t('start'))
		]);
	}

	function choiceScreen(opts) {
		var error = el('p', { class: 'bizforms__error', role: 'alert' });
		var name = 'bizforms-q-' + opts.id;
		var list = el('div', { class: 'bizforms__options' });
		opts.options.forEach(function (o, i) {
			var id = name + '-' + i;
			list.appendChild(el('div', { class: 'bizforms__option' },
				el('input', { type: 'radio', name: name, id: id, value: o.value, checked: answers[opts.id] === o.value, autocomplete: 'off' }),
				el('label', { for: id },
					el('span', { class: 'bizforms__option-label' }, tx(o.label)),
					o.brief ? el('span', { class: 'bizforms__option-brief' }, tx(o.brief)) : null
				)
			));
		});

		frame([
			opts.progress ? el('p', { class: 'bizforms__progress' }, opts.progress) : null,
			el('form', {
				class: 'bizforms__form',
				autocomplete: 'off',
				novalidate: true,
				onsubmit: function (e) {
					e.preventDefault();
					var picked = list.querySelector('input:checked');
					if (!picked) {
						error.textContent = t('choose');
						return;
					}
					answers[opts.id] = picked.value;
					opts.onNext(picked.value);
				}
			},
				el('fieldset', null,
					el('legend', null, el('h2', null, opts.title)),
					opts.brief ? el('p', { class: 'bizforms__brief' }, opts.brief) : null,
					list
				),
				error,
				el('button', { type: 'submit', class: 'bizforms__button' }, t('next'))
			)
		]);
	}

	/** One question answered from a dropdown (for long lists such as states and counties). */
	function selectScreen(opts) {
		var error = el('p', { class: 'bizforms__error', role: 'alert' });
		var selectId = 'bizforms-s-' + opts.id;
		var select = el('select', { id: selectId, name: 'bizforms-s-' + opts.id, autocomplete: 'off', class: 'bizforms__select' },
			el('option', { value: '' }, t('selectPlaceholder')),
			opts.options.map(function (o) {
				return el('option', { value: o.value, selected: answers[opts.id] === o.value }, o.label);
			})
		);

		frame([
			el('form', {
				class: 'bizforms__form',
				autocomplete: 'off',
				novalidate: true,
				onsubmit: function (e) {
					e.preventDefault();
					if (!select.value) {
						error.textContent = t('choose');
						select.focus();
						return;
					}
					answers[opts.id] = select.value;
					opts.onNext(select.value);
				}
			},
				el('h2', null, opts.title),
				opts.brief ? el('p', { class: 'bizforms__brief', id: selectId + '-brief' }, opts.brief) : null,
				el('label', { for: selectId, class: 'bizforms__select-label' }, opts.title),
				select,
				error,
				el('button', { type: 'submit', class: 'bizforms__button' }, t('next'))
			)
		]);
		select.setAttribute('aria-describedby', selectId + '-brief');
	}

	/** Both languages of a UI string, for options built from STR. */
	function both(key) {
		return { es: STR.es[key], en: STR.en[key] };
	}

	function renderState() {
		selectScreen({
			id: 'state',
			title: t('stateTitle'),
			brief: t('stateBrief'),
			options: states.map(function (s) {
				return { value: s.code, label: tx(s.name) + (s.available ? '' : t('stateSoon')) };
			}),
			onNext: function (code) {
				var chosen = states.filter(function (s) { return s.code === code; })[0];
				// A new state means a new pack: forget every answer except the state.
				answers = { state: code };
				if (!chosen || !chosen.available) {
					return go({ name: 'noPack' });
				}
				root.setAttribute('aria-busy', 'true');
				api('packs/' + encodeURIComponent(code))
					.then(function (data) {
						pack = data;
						root.removeAttribute('aria-busy');
						track('step', 'intake', 'state');
						go(counties().length ? { name: 'county' } : { name: 'type' });
					})
					.catch(showLoadError);
			}
		});
	}

	function renderNoPack() {
		frame([
			el('h2', null, t('noPackTitle')),
			el('p', null, t('noPackText')),
			el('p', null, extLink('https://www.sba.gov/business-guide/launch-your-business/apply-licenses-permits', t('sbaLink')))
		]);
	}

	function counties() {
		return (pack && pack.jurisdictions && pack.jurisdictions.counties) || [];
	}

	function findCounty(id) {
		return counties().filter(function (c) { return c.id === id; })[0];
	}

	function findCity(county, id) {
		return ((county && county.cities) || []).filter(function (c) { return c.id === id; })[0];
	}

	function renderCounty() {
		selectScreen({
			id: 'county',
			title: t('countyTitle'),
			brief: t('countyBrief'),
			options: counties().map(function (c) {
				return { value: c.id, label: tx(c.name) };
			}),
			onNext: function (id) {
				var county = findCounty(id);
				delete answers.city;
				delete answers.city_status;
				track('step', 'intake', 'county');
				if (county && county.consolidated_city) {
					// A city and county in one (for example San Francisco).
					answers.city_status = 'consolidated';
					return go({ name: 'type' });
				}
				go({ name: 'cityStatus' });
			}
		});
	}

	function renderCityStatus() {
		choiceScreen({
			id: 'city_status',
			title: t('cityStatusTitle'),
			brief: t('cityStatusBrief'),
			options: [
				{ value: 'city', label: both('cityIn') },
				{ value: 'unincorporated', label: both('cityOut') },
				{ value: 'unsure', label: both('cityUnsure'), brief: both('cityUnsureBrief') }
			],
			onNext: function (value) {
				delete answers.city;
				track('step', 'intake', 'city-status');
				var county = findCounty(answers.county);
				go(value === 'city' && county && county.cities && county.cities.length ? { name: 'city' } : { name: 'type' });
			}
		});
	}

	function renderCity() {
		var county = findCounty(answers.county) || {};
		selectScreen({
			id: 'city',
			title: t('cityTitle'),
			options: (county.cities || []).map(function (c) {
				return { value: c.id, label: tx(c.name) };
			}).concat([{ value: 'other', label: t('cityOther') }]),
			onNext: function () {
				track('step', 'intake', 'city');
				go({ name: 'type' });
			}
		});
	}

	function renderType() {
		choiceScreen({
			id: 'business_type',
			title: t('typeTitle'),
			brief: t('typeBrief'),
			options: (pack.business_types || []).map(function (b) {
				return { value: b.id, label: b.label, brief: b.brief };
			}),
			onNext: function (value) {
				var type = findType(value);
				track('step', 'intake', 'business-type');
				if (type && type.support === 'none') {
					go({ name: 'unsupported', typeId: value });
				} else {
					go({ name: 'question', index: 0 });
				}
			}
		});
	}

	function renderUnsupported(typeId) {
		var type = findType(typeId) || {};
		frame([
			el('h2', null, t('unsupportedTitle')),
			el('p', null, tx(type.message)),
			el('ul', { class: 'bizforms__links' }, (type.links || []).map(function (l) {
				var a = extLink(l.url, tx(l.label));
				return a ? el('li', null, a) : null;
			}))
		]);
	}

	/** An intake question with a `when` is asked only when earlier answers match it. */
	/** Follow-up questions use the same `when` / `when_any` rules as filings. */
	function questionApplies(q) {
		return matches(q);
	}

	function renderQuestion(index) {
		var qs = pack.intake || [];
		var start = index;
		// Skip follow-up questions that don't apply, and forget any earlier answer to them,
		// so an answer given before the user went back and changed course can't count.
		while (qs[index] && !questionApplies(qs[index])) {
			delete answers[qs[index].id];
			index++;
		}
		var q = qs[index];
		// A skipped or finished position is a redirect, not a screen of its own: replace it,
		// so the back button returns to the last question actually shown instead of looping.
		if (!q) {
			track('completed', 'intake');
			screen = { name: 'checklist' };
			return render();
		}
		if (index !== start) {
			screen = { name: 'question', index: index };
		}
		var shown = qs.filter(questionApplies);
		choiceScreen({
			id: q.id,
			title: tx(q.label),
			brief: tx(q.brief),
			options: q.options,
			progress: t('stepOf')(shown.indexOf(q) + 1, shown.length),
			onNext: function () {
				track('step', 'intake', q.id.replace(/_/g, '-'));
				go({ name: 'question', index: index + 1 });
			}
		});
	}

	function renderChecklist() {
		var filings = (pack.filings || []).filter(matches).sort(function (a, b) {
			return (a.order || 0) - (b.order || 0);
		});
		var flagged = (pack.intake || []).some(function (q) {
			return (q.options || []).some(function (o) {
				return o.flag === 'industry' && answers[q.id] === o.value;
			});
		});

		var finder = pack.permit_finder;

		frame([
			el('h2', null, t('checklistTitle')),
			el('p', null, filings.length ? t('checklistIntro')(placeName()) : t('checklistNone')),
			flagged ? el('div', { class: 'bizforms__notice', role: 'note' },
				el('p', null, tx(pack.industry_notice)),
				finder ? el('p', null, extLink(finder.url, tx(finder.label))) : null
			) : null,
			el('ol', { class: 'bizforms__checklist' }, filings.map(filingCard)),
			el('p', null, el('button', {
				type: 'button',
				class: 'bizforms__button bizforms__button--secondary',
				onclick: function () {
					clearAll();
					pack = null;
					history = [];
					screen = { name: 'state' };
					render();
				}
			}, t('restart')))
		]);
	}

	/** "Condado de Fresno, California" — from the answers, in the current language. */
	function placeName() {
		var state = states.filter(function (s) { return s.code === answers.state; })[0];
		var county = findCounty(answers.county);
		var city = findCity(county, answers.city);
		var parts = [];
		if (city) {
			parts.push(tx(city.name));
		} else if (county) {
			parts.push(county.consolidated_city ? tx(county.name) : t('countyName')(tx(county.name)));
		}
		parts.push(state ? tx(state.name) : tx(pack.name));
		return parts.join(', ');
	}

	/**
	 * Where a local filing is filed, from the pack's jurisdictions:
	 * county.offices[filingId] or city.offices[filingId], each { name, url }.
	 * Returns { office, fallback }: the office record if the pack has one, else fallback text.
	 */
	function officeOf(f) {
		if (!f.county_specific && !f.city_specific) {
			return {};
		}
		var county = findCounty(answers.county);
		var city = findCity(county, answers.city);
		var office = null;
		var fallback;

		if (f.city_specific) {
			if (city && city.offices && city.offices[f.id]) {
				office = city.offices[f.id];
			} else if (answers.city_status === 'unincorporated' || answers.city_status === 'consolidated') {
				office = county && county.offices && county.offices[f.id];
				fallback = county ? t('officeCounty')(tx(county.name)) : null;
			} else if (answers.city_status === 'city') {
				fallback = t('officeCity');
			} else {
				fallback = t('officeUnsure');
			}
		} else {
			// A county filing, unless the city has its own office for it
			// (e.g. Pasadena, Long Beach and Vernon run their own health departments).
			office = (city && city.offices && city.offices[f.id]) || (county && county.offices && county.offices[f.id]);
			fallback = county ? t('officeCounty')(tx(county.name)) : null;
		}
		return { office: office || null, fallback: fallback || null };
	}

	/** The office as a node for the checklist card, or null for filings that are not local. */
	function officeFor(f) {
		var found = officeOf(f);
		var office = found.office;
		var fallback = found.fallback;
		if (office) {
			var link = extLink(office.url, tx(office.name)) || document.createTextNode(tx(office.name));
			// A note, e.g. for a city that has no general business license.
			return office.note ? [link, el('br'), el('span', { class: 'bizforms__office-note' }, tx(office.note))] : link;
		}
		return fallback ? document.createTextNode(fallback) : null;
	}

	function filingCard(f) {
		var office = officeFor(f);
		return el('li', { class: 'bizforms__card' },
			el('h3', null, tx(f.name)),
			el('p', null, tx(f.summary)),
			el('dl', null,
				el('dt', null, t('agency')), el('dd', null, tx(f.agency)),
				office ? [el('dt', null, t('office')), el('dd', null, office)] : null,
				f.fee ? [el('dt', null, t('fee')), el('dd', null, tx(f.fee))] : null,
				f.deadline ? [el('dt', null, t('deadline')), el('dd', null, tx(f.deadline))] : null
			),
			f.warning ? el('p', { class: 'bizforms__warning', role: 'note' }, tx(f.warning)) : null,
			formAction(f),
			el('p', null, el('button', {
				type: 'button',
				class: 'bizforms__link-button',
				onclick: function () { openReport(f.id, 'checklist'); }
			}, t('report')))
		);
	}

	// ================================================================ guided forms
	//
	// A filing's `fields` are shown in steps: consecutive fields with the same
	// `group` share a screen; any other field gets a screen of its own.
	// What goes on the PDF comes from each field's `target` and from the
	// filing's `outputs` (combined values and checkboxes). See README.

	function findFiling(id) {
		return (pack.filings || []).filter(function (f) { return f.id === id; })[0];
	}

	/** Copy-sheet wording: "form" instead of "website" when the filing is a paper form. */
	function sheetText(f, key) {
		return t(f.method === 'mail' && STR[lang][key + 'Paper'] !== undefined ? key + 'Paper' : key);
	}

	function isSheet(f) {
		return f.output === 'copy_sheet' && Array.isArray(f.sheet) && f.sheet.length > 0;
	}

	function isGuided(f) {
		return isSheet(f) || (f.output === 'pdf' && Array.isArray(f.fields) && f.fields.length > 0);
	}

	function formAction(f) {
		if (f.method === 'info') {
			// Explanation only: nothing to fill in here, just the agency's own page.
			var page = extLink(f.url, t('officialPage'));
			return [
				(f.after || []).length ? el('ul', { class: 'bizforms__info-points' }, f.after.map(function (p) { return el('li', null, tx(p)); })) : null,
				page ? el('p', null, page) : null
			];
		}
		if (!isGuided(f)) {
			return el('p', { class: 'bizforms__soon' }, t('soon'));
		}
		if (!isSheet(f) && !f.template_url) {
			return el('p', { class: 'bizforms__soon' }, t('formUnavailable'));
		}
		return el('button', {
			type: 'button',
			class: 'bizforms__button',
			onclick: function () { go({ name: 'formIntro', filing: f.id }); }
		}, isSheet(f) ? t('sheetStart') : t('formStart'));
	}

	/**
	 * Copy sheet rows, grouped by the agency website's screens:
	 * [{ title, rows: [{ label (English, as on the website), label_es, value, note }] }].
	 * SSN and ITIN values are never printed: the user types them on the agency's site.
	 */
	function sheetOf(f) {
		return (f.sheet || []).filter(function (s) { return !s.when || condTrue(f, s.when); }).map(function (s) {
			return {
				title: tx(s.section),
				title_en: s.section && s.section.en,
				rows: (s.rows || []).filter(function (r) { return !r.when || condTrue(f, r.when); }).map(function (r) {
					var value = '';
					if (r.sensitive) {
						value = t('typeYourself');
					} else if (r.template !== undefined) {
						value = fillTemplate(f, r.template);
					} else if (r.value !== undefined) {
						value = tx(r.value);
					}
					return { label: r.label || '', label_es: tx(r.label_es), value: value, note: tx(r.note), sensitive: !!r.sensitive };
				})
			};
		}).filter(function (s) { return s.rows.length; });
	}

	function sheetView(f) {
		return el('div', { class: 'bizforms__sheet' }, sheetOf(f).map(function (s, i) {
			return el('section', { class: 'bizforms__sheet-section' },
				el('h4', null, (i + 1) + '. ' + s.title),
				el('dl', null, s.rows.map(function (r) {
					return [
						el('dt', null,
							el('span', { lang: 'en', class: 'bizforms__official-en' }, r.label),
							r.label_es ? el('span', { class: 'bizforms__muted' }, ' · ' + r.label_es) : null
						),
						el('dd', null,
							r.value ? el('span', { lang: r.sensitive ? lang : 'en', class: r.sensitive ? 'bizforms__muted' : 'bizforms__preview-value' }, r.value) : null,
							r.note ? el('span', { class: 'bizforms__sheet-note' }, r.note) : null
						)
					];
				}))
			);
		}));
	}

	function fa(f) {
		formAnswers[f.id] = formAnswers[f.id] || {};
		return formAnswers[f.id];
	}

	function fieldById(f, id) {
		return (f.fields || []).filter(function (x) { return x.id === id; })[0];
	}

	/** Special values from the intake, usable as defaults and in templates. */
	function special(name) {
		var state = states.filter(function (s) { return s.code === answers.state; })[0];
		var county = findCounty(answers.county);
		switch (name) {
			case 'state_code': return answers.state || '';
			case 'state': return state ? state.name.en : '';
			case 'county': return county ? (typeof county.name === 'string' ? county.name : county.name.en) : '';
			case 'today': return formatDate(new Date().toISOString().slice(0, 10));
			default: return '';
		}
	}

	function resolveDefault(field) {
		var d = field.default;
		if (typeof d === 'string' && d.charAt(0) === '$') {
			return special(d.slice(1));
		}
		return d === undefined ? '' : d;
	}

	/** Raw value of a key: this form's answer, its default, or an intake answer. */
	function raw(f, key) {
		var a = fa(f);
		var field = fieldById(f, key);
		if (field) {
			if (!isVisible(f, field)) {
				return field.hasOwnProperty('fixed') ? field.fixed : resolveDefault(field);
			}
			return a.hasOwnProperty(key) ? a[key] : resolveDefault(field);
		}
		return answers[key];
	}

	function condTrue(f, cond) {
		return Object.keys(cond || {}).every(function (k) {
			return allows(cond[k], raw(f, k));
		});
	}

	function isVisible(f, field) {
		if (field.type === 'hidden') {
			return false;
		}
		return !field.show_if || condTrue(f, field.show_if);
	}

	/** Steps: [{ id, fields: [field] }], only steps with a visible field. */
	function stepsOf(f) {
		var steps = [];
		(f.fields || []).forEach(function (field) {
			var key = field.group || field.id;
			var last = steps[steps.length - 1];
			if (last && last.id === key && field.group) {
				last.fields.push(field);
			} else {
				steps.push({ id: key, fields: [field] });
			}
		});
		return steps.filter(function (s) {
			return s.fields.some(function (field) { return isVisible(f, field); });
		});
	}

	// ---------------------------------------------------------------- formatting for the English form
	function digits(v) {
		return String(v || '').replace(/\D/g, '');
	}

	function localToday() {
		var d = new Date();
		return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
	}

	function formatDate(iso) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
		return m ? m[2] + '/' + m[3] + '/' + m[1] : '';
	}

	function optionOf(field, value) {
		return (field.options || []).filter(function (o) { return o.value === value; })[0];
	}

	/** A field's value as it is written on the official (English) form. */
	function formatted(f, key) {
		var v = raw(f, key);
		var field = fieldById(f, key);
		if (v === undefined || v === null) {
			return '';
		}
		if (!field) {
			return String(v);
		}
		var d = digits(v);
		switch (field.type) {
			case 'ssn':
			case 'itin':
				return d.length === 9 ? d.slice(0, 3) + '-' + d.slice(3, 5) + '-' + d.slice(5) : '';
			case 'ein':
				return d.length === 9 ? d.slice(0, 2) + '-' + d.slice(2) : '';
			case 'phone':
				return d.length === 10 ? '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6) : '';
			case 'zip':
				return d.length === 9 ? d.slice(0, 5) + '-' + d.slice(5) : d;
			case 'date':
				return formatDate(v);
			case 'state':
				return String(v).trim().toUpperCase();
			case 'choice':
			case 'select':
				var o = optionOf(field, v);
				return o ? (o.en !== undefined ? o.en : (o.label && o.label.en) || o.value) : '';
			case 'checkbox':
				return v ? 'yes' : '';
			default:
				return String(v).replace(/\s+/g, ' ').trim();
		}
	}

	/**
	 * "{a} {b}, {$state_code}" -> text; empty if every referenced value is empty.
	 * {key:initial} keeps only the first letter; {key|-} uses "-" when the value is empty.
	 */
	function fillTemplate(f, tpl) {
		var any = false;
		var out = String(tpl).replace(/\{(\$?[a-z0-9_]+)(?::([a-z]+))?(?:\|([^}]*))?\}/g, function (m, key, filter, fallback) {
			var v = key.charAt(0) === '$' ? special(key.slice(1)) : formatted(f, key);
			if (v && filter === 'initial') {
				v = v.replace(/[^A-Za-zÀ-ÿ]/g, '').charAt(0).toUpperCase();
			}
			if (v) {
				any = true;
			} else if (fallback !== undefined) {
				v = fallback;
			}
			return v;
		});
		if (!any && /\{/.test(tpl)) {
			return '';
		}
		return out.replace(/\s+/g, ' ').replace(/\s+,/g, ',').replace(/,(\s*,)+/g, ',').replace(/^[\s,]+|[\s,]+$/g, '');
	}

	/**
	 * Everything that will be written on the PDF, in form order:
	 * [{ kind: 'text'|'check', pdf, value, line, line_es }].
	 */
	function outputsOf(f) {
		var list = [];
		(f.fields || []).forEach(function (field) {
			var targets = field.target ? (Array.isArray(field.target) ? field.target : [field.target]) : [];
			targets.forEach(function (tg) {
				if (!tg.pdf_field) {
					return;
				}
				if (tg.when && !condTrue(f, tg.when)) {
					return;
				}
				list.push({
					kind: 'text',
					pdf: tg.pdf_field,
					value: fillTemplate(f, tg.template || '{' + field.id + '}'),
					line: tg.line || field.official_text,
					line_es: tg.line_es || field.official_text_es,
					order: tg.order || 0
				});
			});
		});
		(f.outputs || []).forEach(function (o) {
			if (o.when && !condTrue(f, o.when)) {
				return;
			}
			if (o.pdf_checkbox) {
				// `option`: for one checkbox field with several boxes, the export value of the box to check.
				list.push({ kind: 'check', pdf: o.pdf_checkbox, option: o.option, value: true, line: o.line, line_es: o.line_es, order: o.order || 0 });
			} else if (o.pdf_field) {
				list.push({
					kind: 'text',
					pdf: o.pdf_field,
					value: o.template !== undefined ? fillTemplate(f, o.template) : String(o.value || ''),
					line: o.line,
					line_es: o.line_es,
					order: o.order || 0
				});
			}
		});
		return list.sort(function (a, b) { return a.order - b.order; });
	}

	// ---------------------------------------------------------------- validation
	// Characters the PDF's standard font (WinAnsi) can print: Latin letters with
	// accents and ñ, digits, common punctuation.
	var PRINTABLE = /^[\x20-\x7E\xA0-\xFF‘’“”–—…€\n]*$/;

	function validate(field, v) {
		var empty = v === undefined || v === null || String(v).trim() === '' || v === false;
		if (empty) {
			return field.required ? (tx(field.validation) || t('errRequired')) : '';
		}
		var s = String(v);
		var d = digits(s);
		var bad = '';
		switch (field.type) {
			case 'ssn':
			case 'itin':
				bad = d.length === 9 ? '' : t('errSsn');
				break;
			case 'ein':
				bad = d.length === 9 ? '' : t('errEin');
				break;
			case 'phone':
				bad = d.length === 10 ? '' : t('errPhone');
				break;
			case 'zip':
				bad = d.length === 5 || d.length === 9 ? '' : t('errZip');
				break;
			case 'date':
				bad = formatDate(s) ? '' : t('errDate');
				if (!bad && field.no_future && s > localToday()) {
					bad = t('errFuture');
				}
				break;
			case 'state':
				bad = /^[A-Za-z]{2}$/.test(s.trim()) ? '' : t('errState');
				break;
			case 'number':
				bad = /^\d{1,6}$/.test(s.trim()) ? '' : t('errNumber');
				break;
			case 'email':
				bad = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s.trim()) ? '' : t('errEmail');
				break;
		}
		if (bad) {
			return tx(field.validation) || bad;
		}
		if (!PRINTABLE.test(s)) {
			return t('errChars');
		}
		if (field.maxlength && s.trim().length > field.maxlength) {
			return t('errTooLong')(field.maxlength);
		}
		return '';
	}

	// ---------------------------------------------------------------- form screens
	function renderFormIntro(id) {
		var f = findFiling(id);
		if (!f) {
			return renderChecklist();
		}
		frame([
			el('h2', null, tx(f.name)),
			el('h3', null, t('formWhat')),
			el('p', null, tx(f.summary)),
			el('dl', { class: 'bizforms__facts' },
				el('dt', null, t('agency')), el('dd', null, tx(f.agency)),
				f.fee ? [el('dt', null, t('fee')), el('dd', null, tx(f.fee))] : null,
				f.deadline ? [el('dt', null, t('deadline')), el('dd', null, tx(f.deadline))] : null
			),
			f.intro ? el('p', null, tx(f.intro)) : null,
			Array.isArray(f.need) && f.need.length ? [
				el('h3', null, t('formNeed')),
				el('ul', null, f.need.map(function (n) { return el('li', null, tx(n)); }))
			] : null,
			f.after_summary ? [el('h3', null, t('formAfterIntro')), el('p', null, tx(f.after_summary))] : null,
			isSheet(f) && f.screens_verified === false ? el('p', { class: 'bizforms__notice', role: 'note' }, sheetText(f, 'sheetUnverified')) : null,
			el('p', { class: 'bizforms__notice', role: 'note' }, t('formNoSave')),
			el('button', {
				type: 'button',
				class: 'bizforms__button',
				onclick: function () {
					track('started', f.id);
					go({ name: 'formStep', filing: f.id, index: 0 });
				}
			}, t('formBegin'))
		]);
	}

	var uid = 0;

	/** Builds one field's input + help. Returns { node, read: () => value, error: el }. */
	function fieldControl(f, field) {
		uid += 1;
		// Random-looking ids/names so browsers do not recognise and autofill fields.
		var base = 'bf' + uid + Math.random().toString(36).slice(2, 7);
		var current = fa(f).hasOwnProperty(field.id) ? fa(f)[field.id]
			: (field.share && shared.hasOwnProperty(field.share) ? shared[field.share] : resolveDefault(field));
		var briefId = base + '-brief';
		var errId = base + '-err';
		var error = el('p', { class: 'bizforms__error', id: errId, role: 'alert' });
		var labelText = [tx(field.label), field.required ? null : ' ' + t('optional')];
		var control;
		var read;

		if (field.type === 'choice') {
			var list = el('div', { class: 'bizforms__options', role: 'radiogroup', 'aria-describedby': briefId });
			(field.options || []).forEach(function (o, i) {
				var oid = base + '-' + i;
				list.appendChild(el('div', { class: 'bizforms__option' },
					el('input', { type: 'radio', name: base, id: oid, value: o.value, checked: current === o.value, autocomplete: 'off' }),
					el('label', { for: oid },
						el('span', { class: 'bizforms__option-label' }, tx(o.label)),
						o.brief ? el('span', { class: 'bizforms__option-brief' }, tx(o.brief)) : null
					)
				));
			});
			control = el('fieldset', { class: 'bizforms__field' },
				el('legend', { class: 'bizforms__label' }, labelText),
				el('p', { class: 'bizforms__brief', id: briefId }, tx(field.brief)),
				list
			);
			read = function () {
				var c = list.querySelector('input:checked');
				return c ? c.value : '';
			};
		} else {
			var input;
			var common = {
				id: base,
				name: base,
				autocomplete: 'off',
				autocorrect: 'off',
				autocapitalize: field.type === 'text' || field.type === 'textarea' ? 'words' : 'off',
				spellcheck: 'false',
				'data-lpignore': 'true',
				'data-1p-ignore': 'true',
				'data-form-type': 'other',
				'aria-describedby': briefId + ' ' + errId,
				'aria-required': field.required ? 'true' : null,
				class: 'bizforms__input'
			};
			if (field.type === 'textarea') {
				input = el('textarea', Object.assign({ rows: 3 }, common));
				input.value = current || '';
			} else if (field.type === 'select') {
				input = el('select', common,
					el('option', { value: '' }, t('selectPlaceholder')),
					(field.options || []).map(function (o) {
						return el('option', { value: o.value, selected: current === o.value }, tx(o.label));
					})
				);
			} else {
				var numeric = ['ssn', 'itin', 'ein', 'phone', 'zip', 'number'].indexOf(field.type) !== -1;
				var maxl = { ssn: 11, itin: 11, ein: 10, phone: 14, zip: 10, state: 2 }[field.type] || field.maxlength || 200;
				// SSN/ITIN fields never use type="password": that invites password managers to save them.
				input = el('input', Object.assign({
					type: field.type === 'date' ? 'date' : field.type === 'email' ? 'email' : 'text',
					inputmode: numeric ? 'numeric' : field.type === 'email' ? 'email' : null,
					maxlength: field.type === 'date' ? null : maxl
				}, common));
				input.value = current || '';
			}
			control = el('div', { class: 'bizforms__field' },
				el('label', { class: 'bizforms__label', for: base }, labelText),
				el('p', { class: 'bizforms__brief', id: briefId }, tx(field.brief)),
				input
			);
			read = function () {
				return field.type === 'state' ? input.value.trim().toUpperCase() : input.value;
			};
		}

		var node = el('div', { class: 'bizforms__field-wrap' }, control, helpFor(field), error);
		return { node: node, read: read, error: error, field: field, focus: function () {
			var target = node.querySelector('input, select, textarea');
			if (target) {
				target.focus();
			}
		} };
	}

	/** The "Más información" panel: expanded help, official English text and its meaning, example. */
	function helpFor(field) {
		var parts = [];
		if (field.expanded) {
			parts.push(el('p', null, tx(field.expanded)));
		}
		if (field.official_text) {
			parts.push(el('div', { class: 'bizforms__official' },
				el('p', { class: 'bizforms__official-label' }, t('officialText')),
				el('p', { lang: 'en', class: 'bizforms__official-en' }, field.official_text),
				field.official_text_es ? [
					el('p', { class: 'bizforms__official-label' }, t('meaning')),
					el('p', { lang: 'es' }, field.official_text_es)
				] : null
			));
		}
		if (field.example) {
			parts.push(el('p', null, el('strong', null, t('example') + ': '), tx(field.example)));
		}
		if (!parts.length) {
			return null;
		}
		return el('details', { class: 'bizforms__more' }, el('summary', null, t('more')), parts);
	}

	function renderFormStep(id, index) {
		var f = findFiling(id);
		var steps = f ? stepsOf(f) : [];
		var step = steps[index];
		if (!step) {
			return f ? go({ name: 'review', filing: id }) : renderChecklist();
		}
		var controls = step.fields.filter(function (field) { return isVisible(f, field); }).map(function (field) {
			return fieldControl(f, field);
		});
		var title = step.fields[0].group_title || null;

		frame([
			el('p', { class: 'bizforms__progress' }, tx(f.name) + ' · ' + t('stepOfForm')(index + 1, steps.length)),
			el('h2', null, title ? tx(title) : tx(controls[0].field.label)),
			el('form', {
				class: 'bizforms__form',
				autocomplete: 'off',
				novalidate: true,
				onsubmit: function (e) {
					e.preventDefault();
					var firstBad = null;
					controls.forEach(function (c) {
						var v = c.read();
						var msg = validate(c.field, v);
						c.error.textContent = msg;
						if (msg && !firstBad) {
							firstBad = c;
						}
					});
					if (firstBad) {
						firstBad.focus();
						return;
					}
					controls.forEach(function (c) {
						var v = c.read();
						fa(f)[c.field.id] = v;
						if (c.field.share) {
							shared[c.field.share] = v;
						}
					});
					track('step', f.id, String(step.id).replace(/_/g, '-'));
					var next = stepsOf(f); // Answers can show or hide later steps.
					var pos = next.map(function (s) { return s.id; }).indexOf(step.id);
					go(pos + 1 < next.length ? { name: 'formStep', filing: f.id, index: pos + 1 } : { name: 'review', filing: f.id });
				}
			},
				controls.map(function (c) { return c.node; }),
				el('button', { type: 'submit', class: 'bizforms__button' }, t('next'))
			),
			el('p', null, el('button', {
				type: 'button',
				class: 'bizforms__link-button',
				onclick: function () { openReport(f.id, String(step.id)); }
			}, t('report')))
		]);
		// A step whose heading repeats the only field's label: hide the duplicate label visually.
		if (!title && controls.length === 1) {
			var lbl = root.querySelector('.bizforms__label');
			if (lbl) {
				lbl.classList.add('bizforms__visually-hidden');
			}
		}
	}

	/** Answer as the user sees it (Spanish option labels, local formats). */
	function displayAnswer(f, field) {
		var v = raw(f, field.id);
		if (v === undefined || v === null || String(v).trim() === '') {
			return t('blank');
		}
		if (field.type === 'choice' || field.type === 'select') {
			var o = optionOf(field, v);
			return o ? tx(o.label) : String(v);
		}
		if (field.type === 'ssn' || field.type === 'itin') {
			// Show only the last 4 on screen, in case someone is looking over the shoulder.
			return '•••-••-' + digits(v).slice(-4);
		}
		return formatted(f, field.id) || String(v);
	}

	function renderReview(id) {
		var f = findFiling(id);
		if (!f) {
			return renderChecklist();
		}
		var steps = stepsOf(f);
		var status = el('p', { role: 'status', class: 'bizforms__status' });
		var error = el('p', { class: 'bizforms__error', role: 'alert' });
		var sheet = isSheet(f);
		var button = el('button', { type: 'button', class: 'bizforms__button' }, sheet ? t('sheetGenerate') : t('generate'));
		button.addEventListener('click', function () {
			button.disabled = true;
			error.textContent = '';
			status.textContent = t('generating');
			generate(f).then(function () {
				status.textContent = '';
				go({ name: 'done', filing: f.id });
			}).catch(function (err) {
				button.disabled = false;
				status.textContent = '';
				// Never put answers in errors; only our own messages are shown.
				error.textContent = err && err.userMessage ? err.userMessage : t('errGenerate');
			});
		});

		var outputs = outputsOf(f).filter(function (o) { return o.kind === 'check' || o.value; });

		frame([
			el('h2', null, t('reviewTitle')),
			el('p', null, sheet ? sheetText(f, 'sheetReviewIntro') : t('reviewIntro')),
			steps.length ? el('h3', null, t('reviewAnswers')) : null,
			el('dl', { class: 'bizforms__review' }, steps.map(function (s, i) {
				return s.fields.filter(function (field) { return isVisible(f, field); }).map(function (field) {
					return [
						el('dt', null, tx(field.label)),
						el('dd', null,
							el('span', null, displayAnswer(f, field)),
							' ',
							el('button', {
								type: 'button',
								class: 'bizforms__link-button',
								'aria-label': t('change') + ': ' + tx(field.label),
								onclick: function () { go({ name: 'formStep', filing: f.id, index: i }); }
							}, t('change'))
						)
					];
				});
			})),
			el('h3', null, sheet ? sheetText(f, 'sheetPreview') : t('reviewForm')),
			sheet ? sheetView(f) : el('ol', { class: 'bizforms__form-preview' }, outputs.map(function (o) {
				return el('li', null,
					el('p', { lang: 'en', class: 'bizforms__official-en' }, o.line || ''),
					o.line_es ? el('p', { class: 'bizforms__muted' }, o.line_es) : null,
					el('p', { lang: 'en', class: 'bizforms__preview-value' },
						o.kind === 'check' ? t('checked') : (/^\d{3}-\d{2}-\d{4}$/.test(o.value) ? '•••-••-' + o.value.slice(-4) : o.value))
				);
			})),
			error,
			status,
			button
		]);
	}

	function renderDone(id) {
		var f = findFiling(id);
		var files = downloads[id] || {};
		var sheet = isSheet(f);
		// A county filing has no statewide page: link to the user's own office instead.
		var local = officeOf(f).office;
		var portal = sheet ? extLink(f.url || (local && local.url), sheetText(f, 'openPortal')) : null;
		if (portal) {
			portal.className = 'bizforms__button';
		}
		frame([
			el('h2', null, sheet ? t('sheetDoneTitle') : t('doneTitle')),
			el('p', null, sheet ? sheetText(f, 'sheetDoneIntro') : t('doneIntro')),
			portal ? el('p', null, portal) : null,
			files.form ? el('p', null, el('a', { class: sheet ? 'bizforms__button bizforms__button--secondary' : 'bizforms__button', href: files.form, download: fileName(f, 'form') }, sheet ? t('downloadSheet') : t('downloadForm'))) : null,
			sheet ? sheetView(f) : null,
			files.instructions ? el('p', null, el('a', { class: 'bizforms__button bizforms__button--secondary', href: files.instructions, download: fileName(f, 'instructions') }, t('downloadInstructions'))) : null,
			el('h3', null, t('afterTitle')),
			el('ol', { class: 'bizforms__steps' }, (f.after || []).map(function (s) { return el('li', null, tx(s)); })),
			el('p', null, t('printHelp')),
			el('p', { class: 'bizforms__notice', role: 'note' }, t('deleteReminder')),
			el('p', null, el('button', {
				type: 'button',
				class: 'bizforms__button bizforms__button--secondary',
				onclick: function () {
					history = [];
					screen = { name: 'checklist' };
					render();
				}
			}, t('backToList')))
		]);
	}

	function fileName(f, kind) {
		var slug = (f.file_name || f.id).replace(/[^A-Za-z0-9-]/g, '');
		if (isSheet(f)) {
			return slug + '-hoja-para-copiar.pdf';
		}
		return kind === 'form' ? slug + '.pdf' : slug + '-instrucciones.pdf';
	}

	// ---------------------------------------------------------------- PDF generation (in the browser only)
	function userError(key) {
		var e = new Error(key);
		e.userMessage = t(key);
		return e;
	}

	function generate(f) {
		var Lib = window.PDFLib;
		if (Lib && isSheet(f)) {
			return api('generate', { method: 'POST', body: { filing: f.id } })
				.catch(function (err) {
					var e = new Error('limit');
					e.userMessage = (err && err.serverMessage) || t('errGenerate');
					throw e;
				})
				.then(function () { return buildSheet(f); })
				.then(function (bytes) {
					var prev = downloads[f.id] || {};
					Object.keys(prev).forEach(function (k) { URL.revokeObjectURL(prev[k]); });
					var url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
					downloads[f.id] = { form: url };
					track('completed', f.id);
					triggerDownload(url, fileName(f, 'form'));
				});
		}
		if (!Lib || !f.template_url) {
			return Promise.reject(userError('errGenerate'));
		}
		// 1. Count this document against the daily limit (filing id only).
		return api('generate', { method: 'POST', body: { filing: f.id } })
			.catch(function (err) {
				var e = new Error('limit');
				e.userMessage = (err && err.serverMessage) || t('errGenerate');
				throw e;
			})
			// 2. Load the blank official form from this site's media library.
			.then(function () {
				return fetch(f.template_url, { credentials: 'same-origin' }).then(function (res) {
					if (!res.ok) {
						throw userError('errTemplate');
					}
					return res.arrayBuffer();
				});
			})
			.then(function (bytes) {
				return Lib.PDFDocument.load(bytes);
			})
			// 3. Fill it.
			.then(function (doc) {
				var form = doc.getForm();
				outputsOf(f).forEach(function (o) {
					try {
						if (o.kind === 'check' && o.option) {
							checkOption(form.getCheckBox(o.pdf), o.option);
						} else if (o.kind === 'check') {
							form.getCheckBox(o.pdf).check();
						} else if (o.value) {
							var field = form.getTextField(o.pdf);
							var max = field.getMaxLength();
							field.setText(max ? o.value.slice(0, max) : o.value);
						}
					} catch (e) {
						// The official form no longer has this field: it was revised.
						throw userError('errTemplate');
					}
				});
				return doc.save();
			})
			// 4. Hand the file to the user, and build the instructions sheet.
			.then(function (bytes) {
				var formUrl = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
				return buildInstructions(f).then(function (instrBytes) {
					var prev = downloads[f.id] || {};
					Object.keys(prev).forEach(function (k) { URL.revokeObjectURL(prev[k]); });
					downloads[f.id] = {
						form: formUrl,
						instructions: URL.createObjectURL(new Blob([instrBytes], { type: 'application/pdf' }))
					};
					track('completed', f.id);
					triggerDownload(formUrl, fileName(f, 'form'));
				});
			});
	}

	/** Check the box whose export value is `option` in a checkbox field that has several boxes. */
	function checkOption(box, option) {
		var Lib = window.PDFLib;
		var on = Lib.PDFName.of(option);
		var widgets = box.acroField.getWidgets();
		var found = false;
		widgets.forEach(function (w) {
			var wOn = w.getOnValue();
			var match = wOn === on;
			found = found || match;
			w.setAppearanceState(match ? on : Lib.PDFName.of('Off'));
		});
		if (!found) {
			throw new Error('option');
		}
		box.acroField.dict.set(Lib.PDFName.of('V'), on);
	}

	function triggerDownload(url, name) {
		var a = el('a', { href: url, download: name, style: 'display:none' });
		document.body.appendChild(a);
		a.click();
		a.remove();
	}

	var DISCLAIMER = {
		es: 'Esta herramienta no da asesoría legal ni de impuestos. No es una agencia del gobierno ni está afiliada con ninguna. Las tarifas se pagan directamente a la agencia. Usted revisa, firma y presenta sus documentos.',
		en: 'This tool does not provide legal or tax advice. It is not a government agency and is not affiliated with any government agency. Fees are paid directly to the agency. You review, sign and file your own documents.'
	};

	/** A separate instructions PDF: after-filing steps and the disclaimer. Never added to the official form. */
	/**
	 * A letter-size text document. Calls build(w) with a writer:
	 * w.write(text, style, gap, indent) where style is 'title', 'heading', 'body', 'bold', 'value' or 'small'.
	 */
	function makeTextPdf(build) {
		var Lib = window.PDFLib;
		return Lib.PDFDocument.create().then(function (doc) {
			return Promise.all([
				doc.embedFont(Lib.StandardFonts.Helvetica),
				doc.embedFont(Lib.StandardFonts.HelveticaBold),
				doc.embedFont(Lib.StandardFonts.CourierBold)
			]).then(function (fonts) {
				var styles = {
					title: { font: fonts[1], size: 16 },
					heading: { font: fonts[1], size: 13 },
					body: { font: fonts[0], size: 11 },
					bold: { font: fonts[1], size: 11 },
					value: { font: fonts[2], size: 12 },
					small: { font: fonts[0], size: 9 }
				};
				var margin = 54;
				var page = doc.addPage([612, 792]);
				var y = 792 - margin;

				function safe(s) {
					return String(s).replace(/[^\x20-\x7E\xA0-\xFF‘’“”–—…]/g, '');
				}

				var w = {
					write: function (text, style, gap, indent) {
						var st = styles[style] || styles.body;
						var x = margin + (indent || 0);
						wrap(safe(text), st.font, st.size, 612 - margin - x).forEach(function (line) {
							if (y < margin + st.size) {
								page = doc.addPage([612, 792]);
								y = 792 - margin;
							}
							page.drawText(line, { x: x, y: y - st.size, size: st.size, font: st.font });
							y -= st.size * 1.4;
						});
						y -= gap || 0;
					},
					space: function (n) {
						y -= n;
					}
				};
				build(w);
				// Disclaimer in both languages at the end of every document we create.
				w.space(10);
				w.write(DISCLAIMER.es, 'small', 4);
				w.write(DISCLAIMER.en, 'small', 0);
				return doc.save();
			});
		});
	}

	function writeAfter(w, f) {
		w.write(t('afterTitle'), 'heading', 4);
		(f.after || []).forEach(function (s, i) {
			w.write((i + 1) + '. ' + tx(s), 'body', 4);
		});
		w.space(8);
		w.write(t('printHelp'), 'body', 6);
		w.write(t('deleteReminder'), 'bold', 8);
	}

	function buildInstructions(f) {
		return makeTextPdf(function (w) {
			w.write(t('instructionsTitle') + ': ' + tx(f.name), 'title', 6);
			w.write(tx(f.agency), 'body', 12);
			writeAfter(w, f);
		});
	}

	/** The copy sheet: what to type on each screen of the agency's website, in order. */
	function buildSheet(f) {
		return makeTextPdf(function (w) {
			w.write(t('sheetTitle') + ': ' + tx(f.name), 'title', 4);
			w.write(tx(f.agency) + (f.url ? ' - ' + f.url : ''), 'body', 8);
			w.write(sheetText(f, 'sheetHow'), 'body', 12);
			sheetOf(f).forEach(function (s, i) {
				w.write((i + 1) + '. ' + s.title + (s.title_en && s.title_en !== s.title ? ' (' + s.title_en + ')' : ''), 'heading', 6);
				s.rows.forEach(function (r) {
					w.write(r.label + (r.label_es ? '  -  ' + r.label_es : ''), 'bold', 2, 10);
					if (r.value) {
						w.write(r.value, r.sensitive ? 'body' : 'value', 2, 22);
					}
					if (r.note) {
						w.write(r.note, 'small', 2, 22);
					}
					w.space(6);
				});
				w.space(6);
			});
			w.space(6);
			writeAfter(w, f);
		});
	}

	function wrap(text, font, size, maxWidth) {
		var lines = [];
		String(text).split('\n').forEach(function (para) {
			var line = '';
			para.split(/\s+/).forEach(function (word) {
				var test = line ? line + ' ' + word : word;
				if (font.widthOfTextAtSize(test, size) > maxWidth && line) {
					lines.push(line);
					line = word;
				} else {
					line = test;
				}
			});
			lines.push(line);
		});
		return lines;
	}

	// ---------------------------------------------------------------- rules
	function findType(id) {
		return (pack.business_types || []).filter(function (b) { return b.id === id; })[0];
	}

	/** All keys in `cond` must match: { question_id: [allowed values] }. */
	/** One rule value: a list of allowed values, { "not": [...] }, '*' (any non-empty) or a single value. */
	function allows(allowed, v) {
		if (allowed === '*') {
			return v !== undefined && v !== null && String(v).trim() !== '';
		}
		if (allowed && typeof allowed === 'object' && Array.isArray(allowed.not)) {
			return allowed.not.indexOf(v) === -1;
		}
		return Array.isArray(allowed) ? allowed.indexOf(v) !== -1 : v === allowed;
	}

	function condMatches(cond) {
		return Object.keys(cond || {}).every(function (k) {
			return allows(cond[k], answers[k]);
		});
	}

	/** A filing applies when its `when` matches and at least one `when_any` matches. */
	function matches(f) {
		if (f.when && !condMatches(f.when)) {
			return false;
		}
		if (Array.isArray(f.when_any) && f.when_any.length) {
			return f.when_any.some(condMatches);
		}
		return true;
	}

	// ---------------------------------------------------------------- report a problem
	function openReport(filing, step) {
		var status = el('p', { role: 'status' });
		var area = el('textarea', { id: 'bizforms-report', rows: 4, maxlength: 2000, autocomplete: 'off' });
		var dialog = el('dialog', { class: 'bizforms__dialog', 'aria-labelledby': 'bizforms-report-title' });
		var close = function () {
			dialog.close();
			dialog.remove();
		};
		append(dialog, el('form', {
			method: 'dialog',
			onsubmit: function (e) {
				e.preventDefault();
				var text = area.value.trim();
				if (!text) {
					area.focus();
					return;
				}
				api('report', { method: 'POST', body: { filing: filing, step: step, comment: text } })
					.then(function () {
						status.textContent = t('reportThanks');
						setTimeout(close, 1500);
					})
					.catch(function () {
						status.textContent = t('reportError');
					});
			}
		},
			el('h2', { id: 'bizforms-report-title' }, t('reportTitle')),
			el('label', { for: 'bizforms-report' }, t('reportHelp')),
			area,
			status,
			el('div', { class: 'bizforms__actions' },
				el('button', { type: 'submit', class: 'bizforms__button' }, t('reportSend')),
				el('button', { type: 'button', class: 'bizforms__button bizforms__button--secondary', onclick: close }, t('reportCancel'))
			)
		));
		root.appendChild(dialog);
		dialog.showModal();
	}

	// ---------------------------------------------------------------- boot
	function showLoadError(err) {
		root.removeAttribute('aria-busy');
		root.textContent = '';
		append(root, el('p', { class: 'bizforms__error', role: 'alert' }, (err && err.serverMessage) || t('loadError')));
	}

	root.textContent = t('loading');
	api('states')
		.then(function (data) {
			states = Array.isArray(data) ? data : [];
			// States with a pack first, then the rest, each alphabetical in Spanish.
			states.sort(function (a, b) {
				if (a.available !== b.available) {
					return a.available ? -1 : 1;
				}
				return a.name.es.localeCompare(b.name.es, 'es');
			});
			screen = { name: 'ack' };
			render();
		})
		.catch(showLoadError);
})();
