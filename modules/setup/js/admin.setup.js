/**
 * Product Filter by WBW - Smart setup (4.0)
 *
 * Vanilla JS. Seven steps, one question per screen, live preview of the draft on the
 * real shop page (iframe with ?wpf_preview=<draft>), desktop / phone toggle.
 * The markup of every step follows the design canvas (Welcome, WizardFilters, WizardLook,
 * WizardMobile, WizardPublish; Placement and Speed and SEO use the same frame).
 * 4.1.3: the Publish step names the filter, and its words follow the placement picked in step 5.
 *
 * @version 4.0.0
 * @since   4.0.0
 */
( function () {
	'use strict';

	if ( typeof window.wpfSetupData === 'undefined' ) {
		return;
	}
	var D = window.wpfSetupData,
		PRO_LOOKS = [ 'chips', 'swatches' ],
		root = document.getElementById( 'wpfSetup' ),
		pane = document.getElementById( 'wpfSetupStep' ),
		frame = document.getElementById( 'wpfSetupFrame' ),
		frameWrap = document.getElementById( 'wpfSetupFrameWrap' ),
		frameLoading = document.getElementById( 'wpfSetupFrameLoading' ),
		previewKicker = document.getElementById( 'wpfSetupPreviewKicker' ),
		previewNote = document.getElementById( 'wpfSetupPreviewNote' ),
		stepButtons = Array.prototype.slice.call( document.querySelectorAll( '#wpfSetupSteps .wbw-step' ) ),
		deviceButtons = Array.prototype.slice.call( document.querySelectorAll( '#wpfSetupPreview .wbw-seg-ctl button' ) ),
		STEPS = [ 'welcome', 'filters', 'look', 'phone', 'place', 'speed', 'publish' ],
		NEXT_LABEL = {
			welcome: tr( 'Use this filter' ),
			filters: tr( 'Next: how should they look' ),
			look: tr( 'Next: on a phone' ),
			phone: tr( 'Next: where it goes' ),
			place: tr( 'Next: speed and SEO' ),
			speed: tr( 'Next: publish' ),
			publish: tr( 'Publish to my shop' )
		},
		state = {
			step: 'welcome',
			scan: D.scan || null,
			suggestions: D.suggestions || null,
			environment: D.environment || {},
			storeType: '',
			blocks: {},
			title: '',
			// 4.1.4: without Pro the plain look and no drawer (the Chips and Swatches looks and the drawer are Pro).
			style: D.isPro ? 'chips' : 'clean',
			colours: D.colours || {},
			phone: D.isPro ? { drawer: 1, button_text: tr( 'Filters' ), chips: 1, results_button: 1, remember: 1 } : { drawer: 0, button_text: tr( 'Filters' ), chips: 0, results_button: 0, remember: 1 },
			place: 'sidebar',
			selector: ( D.environment && D.environment.loop_selector ) || 'ul.products',
			display_on_page: 'both',
			speed: { wbw_cache_counts: 1, wbw_clean_links: 1, canonical_links: 1, wbw_bot_limit: 1, wbw_allow_ai_shoppers: 1 },
			draft: '',
			previewUrl: '',
			selectorTest: null,
			published: null,
			device: 'desktop',
			done: {}
		},
		previewTimer = null,
		draftSeq = 0;

	if ( ! root || ! pane ) {
		return;
	}

	/* ---------------------------------------------------------------- helpers */

	function esc( s ) {
		return String( s === null || typeof s === 'undefined' ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	// Wizard words: wpfSetupData.l10n holds them translated, keyed by the English text (setup view, 'l10n').
	// Named tr(), not t(): several functions here have a local variable t.
	function tr( s ) {
		return ( D.l10n && D.l10n[ s ] ) || s;
	}
	function num( n ) {
		return Number( n || 0 ).toLocaleString();
	}
	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'mod', 'setup' );
		body.append( 'pl', 'wpf' );
		body.append( 'reqType', 'ajax' );
		body.append( 'wpfNonce', D.nonce );
		Object.keys( data || {} ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( D.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.text().then( function ( text ) {
				try {
					var json = JSON.parse( text );
					if ( json === 0 || json === -1 || json === null ) {
						throw new Error( 'notjson' );
					}
					return json;
				} catch ( e ) {
					// HTML instead of JSON (a PHP error page, a security plugin block, the login page…):
					// pass the status and the first 200 characters on, so the screen can show the reason.
					var err = new Error( 'notjson' );
					err.status = r.status;
					err.snippet = String( text || '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 200 );
					throw err;
				}
			} );
		} );
	}
	function sprintf( s ) {
		var args = Array.prototype.slice.call( arguments, 1 ), i = 0;
		return String( s ).replace( /%(\d+\$)?s/g, function ( m, n ) {
			var idx = n ? parseInt( n, 10 ) - 1 : i++;
			return args[ idx ] === undefined ? '' : args[ idx ];
		} );
	}
	function icon( name, size ) {
		var paths = {
			check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			calendar: '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>'
		};
		return '<svg class="wbw-icon" viewBox="0 0 24 24" aria-hidden="true" style="width:' + ( size || 24 ) + 'px;height:' + ( size || 24 ) + 'px">' + ( paths[ name ] || '' ) + '</svg>';
	}
	function kicker( text ) {
		return '<span class="wbw-kicker">' + esc( text ) + '</span>';
	}
	function toggle( on, label, attrs ) {
		return '<button type="button" class="wbw-toggle" role="switch" aria-checked="' + ( on ? 'true' : 'false' ) + '" aria-label="' + esc( label ) + '" ' + ( attrs || '' ) + '></button>';
	}
	function tag( text, tone ) {
		return '<span class="wbw-tag' + ( tone ? ' wbw-tag--' + tone : '' ) + '">' + esc( text ) + '</span>';
	}
	function buttons( step, extra ) {
		var i = STEPS.indexOf( step ), html = '<div class="wbw-actions wbw-actions--pad">';
		html += '<button type="button" class="wbw-btn wbw-btn--primary" data-go="next">' + esc( NEXT_LABEL[ step ] ) + '</button>';
		if ( i > 0 ) {
			html += '<button type="button" class="wbw-btn" data-go="back">' + esc( tr( 'Back' ) ) + '</button>';
		} else {
			html += '<a class="wbw-btn" href="' + esc( D.filtersUrl + '#new' ) + '">' + esc( tr( 'Build my own' ) ) + '</a>';
		}
		html += extra || '';
		html += '</div>';
		return html;
	}
	function storeLabel() {
		if ( state.storeType && D.types && D.types[ state.storeType ] ) {
			return D.types[ state.storeType ];
		}
		return state.scan && state.scan.store_type ? state.scan.store_type.label : tr( 'general' );
	}
	function themeName() {
		return ( state.environment.theme && state.environment.theme.name ) || tr( 'your theme' );
	}
	function builderNames() {
		var names = { elementor: 'Elementor', divi: 'Divi', bricks: 'Bricks', breakdance: 'Breakdance', oxygen: 'Oxygen', wpbakery: 'WPBakery', avada: 'Avada', beaver: 'Beaver Builder' }, out = [];
		Object.keys( state.environment.builders || {} ).forEach( function ( k ) {
			if ( state.environment.builders[ k ] ) {
				out.push( names[ k ] || k );
			}
		} );
		return out;
	}
	function enabledItems() {
		return ( state.suggestions ? state.suggestions.items : [] ).filter( function ( it ) {
			return state.blocks[ it.key ];
		} );
	}
	function setPane( html ) {
		pane.innerHTML = html;
		var h = pane.querySelector( 'h1' );
		if ( h ) {
			h.setAttribute( 'tabindex', '-1' );
			h.focus( { preventScroll: true } );
		}
		var aside = document.getElementById( 'wpfPublishAside' );
		if ( aside ) {
			aside.hidden = state.step !== 'publish';
		}
	}

	/* ---------------------------------------------------------------- step pills */

	function paintSteps() {
		var cur = STEPS.indexOf( state.step );
		stepButtons.forEach( function ( b ) {
			var key = b.getAttribute( 'data-step' ), i = STEPS.indexOf( key ), done = state.done[ key ] || i < cur;
			b.setAttribute( 'aria-current', key === state.step ? 'step' : 'false' );
			if ( key !== state.step ) {
				b.removeAttribute( 'aria-current' );
			}
			if ( done && key !== state.step ) {
				b.innerHTML = icon( 'check', 14 ) + esc( b.getAttribute( 'data-label' ) );
			} else {
				b.textContent = b.getAttribute( 'data-n' ) + ' ' + b.getAttribute( 'data-label' );
			}
			b.disabled = ! state.scan;
		} );
		// The connectors between the pills: ink up to the current step, hairline after it.
		Array.prototype.forEach.call( document.querySelectorAll( '#wpfSetupSteps .wbw-join' ), function ( j, i ) {
			j.classList.toggle( 'done', i < cur );
		} );
		root.setAttribute( 'data-step', state.step );
	}
	stepButtons.forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			go( b.getAttribute( 'data-step' ) );
		} );
	} );

	/* ---------------------------------------------------------------- preview */

	var previewCtl = window.wbwPreview ? window.wbwPreview( frameWrap, frame ) : null;
	function setDevice( device, silent ) {
		state.device = device;
		deviceButtons.forEach( function ( b ) {
			b.setAttribute( 'aria-pressed', b.getAttribute( 'data-device' ) === device ? 'true' : 'false' );
		} );
		if ( previewCtl ) {
			previewCtl.setDevice( device );
		}
		if ( ! silent ) {
			reloadFrame();
		}
	}
	deviceButtons.forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			setDevice( b.getAttribute( 'data-device' ) );
		} );
	} );

	function choices() {
		var blocks = enabledItems().map( function ( it ) {
			return { key: it.key, kind: it.kind, block: it.block, attr_id: it.attr_id, name: it.name, settings: it.settings || {} };
		} );
		return {
			title: state.title,
			store_type: state.storeType || ( state.scan && state.scan.store_type ? state.scan.store_type.type : '' ),
			style: state.style,
			colours: state.colours,
			phone: state.phone,
			place: state.place,
			selector: state.selector,
			display_on_page: state.display_on_page,
			blocks: blocks,
			speed: state.speed
		};
	}
	function frameDoc() {
		try {
			return frame.contentDocument;
		} catch ( e ) {
			return null;
		}
	}
	function reloadFrame() {
		if ( ! state.previewUrl ) {
			return;
		}
		frameLoading.classList.add( 'is-on' );
		frame.src = state.previewUrl;
	}
	frame.addEventListener( 'load', function () {
		frameLoading.classList.remove( 'is-on' );
		// A theme that builds the shop page from its own template prints no draft: the preview puts it on the page.
		if ( ! previewCtl || ! state.draft || ! previewCtl.missing() ) {
			return;
		}
		post( 'woobewoo_pf_setup_preview_html', { draft: state.draft } ).then( function ( res ) {
			var note = document.getElementById( 'wpfSetupPreviewNote' );
			if ( res && res.html && previewCtl.inject( res.html, res.data && res.data.css ) && note && D.i18n.previewPlaced ) {
				note.textContent = D.i18n.previewPlaced;
			}
		} ).catch( function () {} );
	} );
	/**
	 * Save the draft, then update the iframe: swap the filter HTML in place when the page
	 * already shows a draft at the same place, else reload the iframe with the draft URL.
	 */
	function schedulePreview( forceReload ) {
		clearTimeout( previewTimer );
		previewTimer = setTimeout( function () {
			var seq = ++draftSeq;
			post( 'woobewoo_pf_setup_draft', { choices: JSON.stringify( choices() ), draft: state.draft } ).then( function ( res ) {
				if ( seq !== draftSeq || ! res || ! res.data ) {
					return;
				}
				state.draft = res.data.draft;
				var newUrl = res.data.preview_url, doc = frameDoc(), current = doc && doc.querySelector( '.wpfPreviewDraft' );
				if ( previewCtl ) {
					previewCtl.live( newUrl ); // "View on my shop" and the shop tab it opened follow the draft.
				}
				if ( ! forceReload && current && state.previewUrl === newUrl ) {
					swapPreviewHtml( current );
				} else {
					state.previewUrl = newUrl;
					reloadFrame();
				}
			} ).catch( function () {} );
		}, 400 );
	}
	function swapPreviewHtml( current ) {
		post( 'woobewoo_pf_setup_preview_html', { draft: state.draft } ).then( function ( res ) {
			// Keeps the placement wrapper the page already sized (sidebar column), see wbw-preview.js.
			if ( ! res || ! res.html || ! previewCtl || ! previewCtl.swap( res.html ) ) {
				reloadFrame();
			}
		} ).catch( reloadFrame );
	}

	/* ---------------------------------------------------------------- scan */

	function paintMeter( pct ) {
		var meter = document.getElementById( 'wpfSetupMeter' );
		if ( ! meter ) {
			return;
		}
		var on = Math.round( pct / 100 * 13 );
		Array.prototype.forEach.call( meter.children, function ( s, i ) {
			s.classList.toggle( 'is-on', i < on );
		} );
		meter.setAttribute( 'aria-valuenow', pct );
	}
	function meterHtml() {
		return '<div class="wbw-seg" id="wpfSetupMeter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">' + new Array( 14 ).join( '<span></span>' ) + '</div><p class="wbw-p wbw-muted" id="wpfSetupMeterText" aria-live="polite"></p>';
	}
	function scanningPane() {
		return kicker( tr( 'Step 1 of 7 · We did the homework' ) ) + '<h1 class="wbw-h1 wbw-h1--xl">' + esc( D.i18n.scanning ) + '</h1>' + meterHtml();
	}
	function paintProgress( data ) {
		paintMeter( data.progress || 0 );
		var t = document.getElementById( 'wpfSetupMeterText' );
		if ( t && data.total ) {
			t.textContent = sprintf( D.i18n.scanProgress, num( data.offset || 0 ), num( data.total ) );
		}
	}
	function scanFailedPane( reason ) {
		var html = kicker( tr( 'Step 1 of 7' ) ) + '<h1 class="wbw-h1 wbw-h1--xl">' + esc( D.i18n.scanFailed ) + '</h1>';
		if ( reason ) {
			html += '<p class="wbw-p"><strong>' + esc( D.i18n.scanReason ) + '</strong></p><pre class="wbw-reason">' + esc( reason ) + '</pre>';
		}
		html += '<div class="wbw-actions"><button type="button" class="wbw-btn wbw-btn--primary" data-act="rescan">' + esc( D.i18n.tryAgain ) + '</button></div>';
		return html;
	}
	function noProductsPane( url ) {
		return kicker( tr( 'Step 1 of 7' ) ) + '<h1 class="wbw-h1 wbw-h1--xl">' + esc( D.i18n.noProducts ) + '</h1><p class="wbw-p">' + esc( D.i18n.noProductsP ) + '</p><div class="wbw-actions"><a class="wbw-btn wbw-btn--primary" href="' + esc( url || D.addProductUrl ) + '">' + esc( D.i18n.addProduct ) + '</a><button type="button" class="wbw-btn" data-act="rescan">' + esc( D.i18n.checkAgain ) + '</button></div>';
	}
	/**
	 * Scan the catalogue. Each request processes up to 250 products per database round trip for
	 * at most 20 seconds, then reports progress; we call again at once until done.
	 */
	function scan( force ) {
		state.scanning = true;
		if ( ! document.getElementById( 'wpfSetupMeter' ) ) {
			setPane( scanningPane() );
		}
		paintMeter( force ? 0 : ( D.progress || 0 ) );
		post( 'woobewoo_pf_setup_scan', { force: force ? '1' : '0' } ).then( function ( res ) {
			if ( ! res || ! res.data ) {
				throw new Error( 'nodata' );
			}
			if ( res.data.error ) {
				var e = new Error( 'server' );
				e.reason = res.data.error;
				throw e;
			}
			if ( res.data.empty ) {
				state.scanning = false;
				setPane( noProductsPane( res.data.add_product_url ) );
				return;
			}
			if ( ! res.data.done ) {
				paintProgress( res.data );
				scan( false );
				return;
			}
			paintMeter( 100 );
			state.scanning = false;
			state.scan = res.data.scan;
			state.suggestions = res.data.suggestions;
			state.environment = res.data.environment || state.environment;
			D.attrsWorth = countWorth( state.scan );
			start();
		} ).catch( function ( e ) {
			state.scanning = false;
			var reason = '';
			if ( e && e.reason ) {
				reason = e.reason;
			} else if ( e && e.message === 'notjson' ) {
				reason = sprintf( D.i18n.scanNotJson, e.status || '?' ) + ' ' + ( e.snippet || '' );
			} else if ( e && e.message === 'nodata' ) {
				reason = D.i18n.scanNoData;
			} else if ( e && e.message === 'server' ) {
				reason = D.i18n.error;
			} else {
				reason = D.i18n.scanNetwork + ( e && e.message ? ' (' + e.message + ')' : '' );
			}
			setPane( scanFailedPane( reason ) );
		} );
	}
	// If the owner leaves while a scan is running, the server finishes it in the background.
	window.addEventListener( 'pagehide', function () {
		if ( ! state.scanning || ! navigator.sendBeacon ) {
			return;
		}
		var body = new FormData();
		body.append( 'action', 'woobewoo_pf_setup_scan_background' );
		body.append( 'mod', 'setup' );
		body.append( 'pl', 'wpf' );
		body.append( 'reqType', 'ajax' );
		body.append( 'wpfNonce', D.nonce );
		navigator.sendBeacon( D.ajaxUrl, body );
	} );
	function countWorth( s ) {
		var n = 0;
		( s.attributes || [] ).forEach( function ( a ) {
			if ( a.fill > 60 && a.terms >= 2 ) {
				n++;
			}
		} );
		if ( s.brands && s.brands.taxonomy && s.brands.fill > 60 && s.brands.terms >= 2 ) {
			n++;
		}
		return n;
	}
	function start() {
		state.suggestions.items.forEach( function ( it ) {
			if ( typeof state.blocks[ it.key ] === 'undefined' ) {
				state.blocks[ it.key ] = !! ( it.suggested && ! it.pro_only );
			}
		} );
		state.title = ( state.title || defaultTitle() );
		paintSteps();
		render();
		schedulePreview( true );
		testSelector();
	}

	/**
	 * 4.1.3: "Shop filter", or "Shop filter 2", 3… when the site already has a filter with that name, so the
	 * Filters screen tells them apart even when the owner keeps the suggested name.
	 */
	function defaultTitle() {
		var taken = ( D.filterTitles || [] ).map( function ( t ) {
				return String( t ).trim().toLowerCase();
			} ), name = tr( 'Shop filter' ), n = 2;
		while ( taken.indexOf( name.toLowerCase() ) >= 0 ) {
			name = sprintf( tr( 'Shop filter %s' ), n++ );
		}
		return name;
	}

	/* ---------------------------------------------------------------- self test (product grid) */

	function testSelector() {
		state.selectorTest = { running: true };
		post( 'woobewoo_pf_setup_test_selector', { selector: state.selector } ).then( function ( res ) {
			state.selectorTest = res && res.data ? res.data : { found: false };
			state.selectorTest.message = res && res.messages && res.messages[ 0 ] ? res.messages[ 0 ] : '';
			if ( state.selectorTest.suggest && ! state.selectorTest.found ) {
				state.selector = state.selectorTest.suggest;
				state.selectorTest.found = true;
			}
			if ( state.step === 'welcome' || state.step === 'place' ) {
				render();
			}
		} ).catch( function () {
			state.selectorTest = { found: false, error: 'network' };
		} );
	}
	function gridTag() {
		var t = state.selectorTest;
		if ( ! t || t.running ) {
			return tag( sprintf( tr( 'Theme: %s, checking the product grid…' ), themeName() ), '' );
		}
		if ( t.found ) {
			return tag( sprintf( tr( 'Theme: %s, product grid found' ), themeName() ), 'pass' );
		}
		if ( t.skipped ) {
			return tag( sprintf( tr( 'Theme: %s, store in coming soon mode, grid check skipped' ), themeName() ), '' );
		}
		return tag( sprintf( tr( 'Theme: %s, product grid not found yet' ), themeName() ), 'partial' );
	}
	function gridBanner() {
		var t = state.selectorTest;
		if ( ! t || t.running ) {
			return '<div class="wbw-banner wbw-banner--note">' + esc( tr( 'Checking your shop page for the product grid…' ) ) + '</div>';
		}
		if ( t.found ) {
			return '<div class="wbw-banner wbw-banner--pass">' + esc( sprintf( tr( 'Your product grid was found: %1$s on %2$s.' ), state.selector, themeName() ) ) + ( builderNames().length ? ' ' + esc( sprintf( tr( '%s present.' ), builderNames().join( ', ' ) ) ) : '' ) + ' ' + esc( tr( 'No conflicts.' ) ) + '</div>';
		}
		if ( t.skipped ) {
			return '<div class="wbw-banner wbw-banner--note">' + esc( t.message || tr( 'Your store is in coming soon mode, so we could not check the product grid. The usual selector is set; run the check again once the store is live.' ) ) + '</div>';
		}
		return '<div class="wbw-banner wbw-banner--partial">' + esc( t.message || tr( 'We could not find the product grid. Paste the selector of your product list below and run the check again.' ) ) + '</div>';
	}

	/* ---------------------------------------------------------------- steps */

	function go( step ) {
		if ( STEPS.indexOf( step ) < 0 || ! state.scan ) {
			return;
		}
		state.done[ state.step ] = true;
		state.step = step;
		if ( step === 'phone' && state.device !== 'phone' ) {
			setDevice( 'phone', true );
			reloadFrame();
		} else if ( step !== 'phone' && state.device === 'phone' && ! state.userPickedDevice ) {
			setDevice( 'desktop', true );
			reloadFrame();
		}
		paintSteps();
		render();
		window.scrollTo( { top: 0, behavior: 'smooth' } );
	}
	function render() {
		var fn = { welcome: renderWelcome, filters: renderFilters, look: renderLook, phone: renderPhone, place: renderPlace, speed: renderSpeed, publish: renderPublish }[ state.step ];
		setPane( fn() );
		if ( state.step === 'publish' ) {
			bindCopy( pane ); // 4.1.3: the shortcode in the step itself (Shortcode or block).
		}
		paintPreviewBar();
	}
	function paintPreviewBar() {
		var k = tr( 'Your real shop page · live' ), n = tr( 'This is your shop with real products. Nothing is published yet.' );
		if ( state.step === 'filters' ) {
			n = tr( 'The preview changes as you switch filters on and off.' );
		} else if ( state.step === 'look' ) {
			k = sprintf( tr( 'Your real shop page · %s style' ), D.styles[ state.style ] ? D.styles[ state.style ].label : state.style );
			n = tr( 'Pick a card and the preview changes.' );
		} else if ( state.step === 'phone' ) {
			k = tr( 'Your real shop page · phone' );
			n = ( D.isPro && state.phone.drawer ) ? sprintf( tr( 'When the drawer is closed, a "%s (2)" button floats at the bottom.' ), state.phone.button_text ) : tr( 'On a phone, the blocks stack under each other.' );
		} else if ( state.step === 'place' ) {
			n = tr( 'The preview shows the filter in the spot you pick.' );
		} else if ( state.step === 'speed' ) {
			n = tr( 'These switches do not change the look. They change speed and what Google sees.' );
		} else if ( state.step === 'publish' ) {
			if ( state.place === 'shortcode' ) {
				n = state.published ? tr( 'Published. The preview shows how it looks once you place it. Your shop page is unchanged.' ) : tr( 'This is the draft. It shows only where you paste its shortcode or add its block.' );
			} else {
				n = state.published ? tr( 'Published. This is the live filter.' ) : tr( 'This is your shop with the draft. Publish puts it live.' );
			}
		}
		previewKicker.textContent = k;
		previewNote.textContent = n;
	}

	function renderWelcome() {
		var s = state.scan, conf = Math.round( ( s.store_type.confidence || 0 ) * 100 ), builders = builderNames();
		var html = kicker( tr( 'Step 1 of 7 · We did the homework' ) );
		html += '<h1 class="wbw-h1 wbw-h1--xl">' + esc( sprintf( tr( 'We looked at your %1$s products. Here is a filter built for a %2$s store.' ), num( s.products ), storeLabel() ) ) + '</h1>';
		html += '<p class="wbw-lede">' + esc( sprintf( tr( 'We counted your sizes, colours, brands and prices, and compared them with what %s stores usually use. You can change anything later.' ), storeLabel() ) ) + '</p>';
		html += '<div class="wbw-card wbw-setup__found">' + kicker( tr( 'What we found' ) );
		html += '<div class="wbw-facts">';
		html += '<div><p class="wbw-big">' + esc( num( s.products ) ) + '</p><p>' + esc( sprintf( tr( 'products, %s variations' ), num( s.variations ) ) ) + '</p></div>';
		html += '<div><p class="wbw-big">' + esc( num( D.attrsWorth ) ) + '</p><p>' + esc( tr( 'attributes worth a filter' ) ) + '</p></div>';
		html += '<div><p class="wbw-big">' + esc( conf ) + '%</p><p>' + esc( sprintf( tr( 'sure it is a %s store' ), storeLabel() ) ) + '</p></div>';
		html += '</div>';
		html += '<div class="wbw-hairline-top wbw-tags">' + gridTag();
		if ( builders.length ) {
			html += tag( sprintf( tr( '%s present' ), builders.join( ', ' ) ), 'pass' );
		}
		html += tag( Number( D.hasFilters ) ? sprintf( Number( D.hasFilters ) === 1 ? tr( '%s filter already placed' ) : tr( '%s filters already placed' ), num( D.hasFilters ) ) : tr( 'No filter placed yet' ), '' );
		if ( state.environment.core_filters_block ) {
			html += tag( tr( 'Core Product Filters block is also placed' ), 'partial' );
		}
		html += '</div></div>';
		html += '<div class="wbw-type-pick"><span>' + esc( sprintf( tr( 'Not a %s store?' ), storeLabel() ) ) + '</span><select class="wbw-input" data-act="store-type" aria-label="' + esc( tr( 'Kind of store' ) ) + '"><option value="">' + esc( tr( 'Pick another kind' ) ) + '</option>';
		Object.keys( D.types || {} ).forEach( function ( k ) {
			html += '<option value="' + esc( k ) + '"' + ( k === ( state.storeType || s.store_type.type ) ? ' selected' : '' ) + '>' + esc( D.types[ k ] ) + '</option>';
		} );
		html += '</select></div>';
		if ( D.classicMode ) {
			html += '<p class="wbw-muted">' + esc( tr( 'Classic mode is on, so this filter runs the classic 3.x engine, like your other filters. You can turn Classic mode off on the Filters screen.' ) ) + '</p>';
		}
		html += buttons( 'welcome', '<span class="wbw-live">' + esc( tr( 'Nothing goes live until step 7.' ) ) + '</span>' );
		return html;
	}

	function renderFilters() {
		var items = state.suggestions.items, on = enabledItems().length;
		var html = kicker( tr( 'Step 2 of 7 · One question' ) );
		html += '<h1 class="wbw-h1">' + esc( tr( 'Which filters do you want?' ) ) + '</h1>';
		html += '<p class="wbw-text">' + esc( sprintf( tr( 'We switched on the ones %s stores usually show. Each card says why, what to watch out for, and how many of your products have the value.' ), storeLabel() ) ) + '</p>';
		html += '<p class="wbw-small">' + esc( sprintf( tr( 'The percent on a card is what is typical for %s stores, a starting value. It is not measured on your store.' ), storeLabel() ) ) + '</p>';
		html += '<div class="wbw-sug-cards">';
		items.forEach( function ( it ) {
			var isOn = !! state.blocks[ it.key ], total = state.scan.products, have = Math.max( 0, total - ( it.missing || 0 ) );
			var fillText, fillTone = 'pass';
			if ( it.pro_only ) {
				fillText = tr( 'Needs Pro' );
				fillTone = 'partial';
			} else if ( it.fill_text ) {
				fillText = it.fill_text;
				fillTone = it.fill_tone || 'pass';
			} else if ( it.kind === 'price' ) {
				fillText = it.fill >= 99 ? tr( 'Every product has a price' ) : sprintf( tr( '%1$s of %2$s have a price' ), num( have ), num( total ) );
				fillTone = it.fill > 60 ? 'pass' : 'partial';
			} else if ( it.kind === 'sale' ) {
				fillText = sprintf( tr( '%s products are on sale' ), num( state.scan.sale ) );
				fillTone = state.scan.sale > 0 ? 'pass' : 'partial';
			} else if ( it.kind === 'stock' ) {
				fillText = sprintf( tr( '%s products are out of stock' ), num( state.scan.stock.outofstock || 0 ) );
				fillTone = 'pass';
			} else if ( it.kind === 'rating' ) {
				fillText = sprintf( tr( '%1$s of %2$s have reviews' ), num( state.scan.rating.rated ), num( total ) );
				fillTone = it.suggested ? 'pass' : 'partial';
			} else if ( it.kind === 'category' || it.kind === 'tags' ) {
				fillText = sprintf( it.kind === 'tags' ? tr( '%1$s of %2$s have a tag' ) : tr( '%1$s of %2$s have a category' ), num( Math.round( total * it.fill / 100 ) ), num( total ) );
				fillTone = it.suggested ? 'pass' : 'partial';
			} else {
				fillText = sprintf( tr( '%1$s of %2$s have a %3$s' ), num( have ), num( total ), String( it.name ).toLowerCase() );
				fillTone = it.suggested ? 'pass' : 'partial';
			}
			// The percent is a typical starting value for this kind of store (benchmarks.php), not a measurement of this store or of our users: say so.
			var bench = it.benchmark ? sprintf( tr( 'Typical for %1$s stores (%2$s)' ), storeLabel(), it.benchmark + '%' ) : tr( 'Found in your products' );
			html += '<article class="wbw-sug' + ( isOn ? '' : ' wbw-sug--off' ) + '">';
			html += toggle( isOn, sprintf( isOn ? tr( 'Switch off %s' ) : tr( 'Switch on %s' ), it.name ), 'data-block="' + esc( it.key ) + '"' + ( it.pro_only ? ' disabled' : '' ) );
			html += '<div class="wbw-sug__body"><div class="wbw-sug__head"><span class="wbw-sug__name">' + esc( it.name ) + '</span><span class="wbw-blue">' + esc( bench ) + '</span></div>';
			html += '<p class="wbw-sug__line"><b>' + esc( tr( 'Why:' ) ) + '</b> ' + esc( it.why ) + '</p>';
			html += '<p class="wbw-sug__line wbw-sug__line--watch"><b>' + esc( tr( 'Watch out:' ) ) + '</b> ' + esc( it.watch_out ) + ( ! it.suggested && it.reason ? ' ' + esc( it.reason ) : '' ) + '</p>';
			html += '<div class="wbw-sug__tags">' + tag( fillText, fillTone ) + tag( /index/i.test( it.speed || '' ) ? tr( 'Fast, uses the index' ) : tr( 'Fast' ), '' ) + '</div>';
			html += '</div></article>';
		} );
		( state.suggestions.cards || [] ).forEach( function ( c ) {
			html += '<article class="wbw-sug"><div class="wbw-sug__body"><div class="wbw-sug__head"><span class="wbw-sug__name">' + esc( c.title ) + '</span>' + ( c.tag_text ? tag( c.tag_text, c.tag || '' ) : '' ) + '</div><p class="wbw-sug__line wbw-sug__line--watch">' + esc( c.text ) + '</p>' + ( c.url && c.button ? '<div class="wbw-actions"><a class="wbw-btn wbw-btn--small" href="' + esc( c.url ) + '">' + esc( c.button ) + '</a></div>' : '' ) + '</div></article>';
		} );
		html += '</div>';
		html += buttons( 'filters', '<span class="wbw-live" aria-live="polite">' + esc( sprintf( tr( '%1$s of %2$s filters on' ), on, items.length ) ) + '</span>' );
		return html;
	}

	function lookPic( key ) {
		if ( key === 'clean' ) {
			return '<span class="wbw-look-pic"><span>☑ ' + esc( tr( 'Size' ) ) + ' 42 · 58</span><span>☐ ' + esc( tr( 'Size' ) ) + ' 43 · 61</span><span>☐ ' + esc( tr( 'Size' ) ) + ' 44 · 40</span><span class="wbw-bar-pic"></span></span>';
		}
		if ( key === 'chips' ) {
			return '<span class="wbw-look-pic wbw-look-pic--chips"><span class="wbw-chip-pic wbw-chip-pic--on">42</span><span class="wbw-chip-pic">43</span><span class="wbw-chip-pic">44</span><span class="wbw-chip-pic">' + esc( tr( 'Red' ) ) + '</span><span class="wbw-chip-pic">' + esc( tr( 'Under $120' ) ) + '</span></span>';
		}
		if ( key === 'swatches' ) {
			return '<span class="wbw-look-pic" style="gap:8px"><span style="display:flex;gap:6px"><span class="wbw-mini-dot" style="background:#D63A26"></span><span class="wbw-mini-dot" style="background:#171509"></span><span class="wbw-mini-dot" style="background:#6BBFFF"></span><span class="wbw-mini-dot" style="background:#9DD84F"></span><span class="wbw-mini-dot" style="background:#FFFFFF"></span></span><span style="display:flex;gap:4px"><span class="wbw-sq-pic">40</span><span class="wbw-sq-pic wbw-sq-pic--on">42</span><span class="wbw-sq-pic">44</span></span></span>';
		}
		return '<span class="wbw-look-pic"><span class="wbw-dd-pic">' + esc( tr( 'Size' ) ) + ' <span>⌄</span></span><span class="wbw-dd-pic">' + esc( tr( 'Colour' ) ) + ' <span>⌄</span></span><span class="wbw-dd-pic">' + esc( tr( 'Price' ) ) + ' <span>⌄</span></span></span>';
	}
	function renderLook() {
		var texts = {
			clean: tr( 'Lists with a tick box and a count. Calm, works everywhere.' ),
			chips: tr( 'Round buttons you tap. Great on phones.' ),
			swatches: tr( 'Colours as colours, sizes as squares. Shoppers recognise, not read.' ),
			compact: tr( 'Dropdowns in one row. Saves space above the products.' )
		};
		var html = kicker( tr( 'Step 3 of 7 · Pick a picture, not a name' ) );
		html += '<h1 class="wbw-h1">' + esc( tr( 'How should the filter look?' ) ) + '</h1>';
		html += '<p class="wbw-text">' + esc( tr( 'Colours come from your theme. Pick the shape. You can fine tune every part later in the builder.' ) ) + '</p>';
		html += '<div class="wbw-cards" role="radiogroup" aria-label="' + esc( tr( 'Style' ) ) + '">';
		[ 'clean', 'chips', 'swatches', 'compact' ].forEach( function ( key ) {
			var sel = state.style === key, label = D.styles[ key ] ? D.styles[ key ].label : key,
				locked = ! D.isPro && PRO_LOOKS.indexOf( key ) !== -1;
			html += '<button type="button" class="wbw-card-btn" role="radio" aria-checked="' + ( sel ? 'true' : 'false' ) + '"' + ( locked ? ' aria-disabled="true" disabled' : ' data-style="' + key + '"' ) + '>';
			html += '<span class="wbw-card-btn__pic" aria-hidden="true">' + lookPic( key ) + '</span>';
			html += '<span class="wbw-card-btn__title"><span>' + esc( label ) + '</span><span class="wbw-blue">' + esc( locked ? tr( 'Pro' ) : ( sel ? tr( 'Picked' ) : '' ) ) + '</span></span>';
			html += '<span class="wbw-card-btn__text">' + esc( texts[ key ] ) + '</span></button>';
		} );
		html += '</div>';
		var c = state.colours || {};
		html += '<div class="wbw-colours-row"><span>' + esc( tr( 'Colours from your theme' ) ) + '</span><span class="wbw-swatches" aria-label="' + esc( tr( 'Detected theme colours' ) ) + '"><span class="wbw-swatch" style="background:' + esc( c.ink || '#171509' ) + '"></span><span class="wbw-swatch" style="background:' + esc( c.accent || '#6BBFFF' ) + '"></span><span class="wbw-swatch wbw-swatch--outline" style="background:' + esc( c.paper || '#F7F4EA' ) + '"></span></span><span class="wbw-muted">' + esc( sprintf( tr( 'Read from %s. Change them later in Look.' ), themeName() ) ) + '</span></div>';
		html += buttons( 'look' );
		return html;
	}

	function phoneRow( title, help, key ) {
		return '<div class="wbw-row wbw-row--card"><div class="wbw-row__text"><p class="wbw-row__title">' + esc( title ) + '</p><p class="wbw-row__help">' + esc( help ) + '</p></div>' + toggle( !! state.phone[ key ], title, 'data-phone="' + key + '"' ) + '</div>';
	}
	function renderPhone() {
		var html = kicker( tr( 'Step 4 of 7 · 7 of 10 shoppers are on a phone' ) );
		if ( ! D.isPro ) {
			// 4.1.4: the phone drawer and the picked chips are Pro again; on a phone the free filter stacks its blocks.
			html += '<h1 class="wbw-h1">' + esc( tr( 'On a phone, the blocks stack under each other.' ) ) + '</h1>';
			html += '<p class="wbw-text">' + esc( tr( 'The phone drawer with its "Filters" button and the picked values as chips are part of Pro.' ) ) + '</p>';
			html += '<div class="wbw-rows">';
			html += phoneRow( tr( 'Remember the last filters' ), tr( 'Next visit: "You filtered by size 42 last time. Use it again?" Saved on the shopper\'s phone only.' ), 'remember' );
			html += '</div>';
			html += buttons( 'phone' );
			return html;
		}
		html += '<h1 class="wbw-h1">' + esc( tr( 'On a phone, the filter opens as a drawer.' ) ) + '</h1>';
		html += '<p class="wbw-text">' + esc( tr( 'A button stays at the bottom of the screen. Tap it, pick, see the count, tap "Show results". It is on for every new filter.' ) ) + '</p>';
		html += '<div class="wbw-rows">';
		html += phoneRow( tr( 'Open as a drawer on phones' ), tr( 'Under 768px wide. Desktop keeps the sidebar.' ), 'drawer' );
		html += '<div class="wbw-row wbw-row--card"><label class="wbw-label" for="wpfBtnText">' + esc( tr( 'The button says' ) ) + '</label><input id="wpfBtnText" class="wbw-input" type="text" value="' + esc( state.phone.button_text ) + '" style="width:200px" data-phone-text="1"></div>';
		html += phoneRow( tr( 'Show the count on the button' ), sprintf( tr( '"%s (3)" when three things are picked.' ), state.phone.button_text ), 'results_button' );
		html += phoneRow( tr( 'Show picked things as chips at the top' ), tr( 'Each chip has an x to remove it.' ), 'chips' );
		html += phoneRow( tr( 'Remember the last filters' ), tr( 'Next visit: "You filtered by size 42 last time. Use it again?" Saved on the shopper\'s phone only.' ), 'remember' );
		html += '</div>';
		html += buttons( 'phone' );
		return html;
	}

	function placePic( key ) {
		var inner = {
			sidebar: '<rect x="2" y="2" width="22" height="44" rx="4" fill="#FFFFFF"/><rect x="30" y="2" width="30" height="20" rx="4" fill="#FFFFFF"/><rect x="66" y="2" width="30" height="20" rx="4" fill="#FFFFFF"/><rect x="30" y="26" width="30" height="20" rx="4" fill="#FFFFFF"/><rect x="66" y="26" width="30" height="20" rx="4" fill="#FFFFFF"/>',
			above: '<rect x="2" y="2" width="94" height="12" rx="6" fill="#FFFFFF"/><rect x="2" y="20" width="28" height="26" rx="4" fill="#FFFFFF"/><rect x="35" y="20" width="28" height="26" rx="4" fill="#FFFFFF"/><rect x="68" y="20" width="28" height="26" rx="4" fill="#FFFFFF"/>',
			drawer: '<rect x="2" y="2" width="28" height="26" rx="4" fill="#FFFFFF"/><rect x="35" y="2" width="28" height="26" rx="4" fill="#FFFFFF"/><rect x="68" y="2" width="28" height="26" rx="4" fill="#FFFFFF"/><rect x="24" y="34" width="50" height="12" rx="6" fill="#6BBFFF"/>',
			shortcode: '<rect x="2" y="2" width="94" height="44" rx="6" fill="#FFFFFF"/><text x="49" y="30" text-anchor="middle" font-size="12" font-family="monospace" fill="#171509">[wpf-filters]</text>'
		};
		return '<span class="wbw-place-pic" aria-hidden="true"><svg viewBox="0 0 98 48">' + inner[ key ] + '</svg></span>';
	}
	function renderPlace() {
		var cards = [
			[ 'sidebar', tr( 'In the shop sidebar' ), tr( 'Next to the products. The classic spot shoppers expect.' ) ],
			[ 'above', tr( 'Above the products' ), tr( 'One row of dropdown buttons above the grid, with "All filters" for everything at once.' ) ],
			[ 'drawer', tr( 'Drawer only' ), tr( 'A "Filters" button on every screen size opens the drawer.' ) ],
			[ 'shortcode', tr( 'Shortcode or block' ), tr( 'You place it yourself. We give you the code on the last step.' ) ]
		];
		var html = kicker( tr( 'Step 5 of 7 · One question' ) );
		html += '<h1 class="wbw-h1">' + esc( tr( 'Where should the filter go?' ) ) + '</h1>';
		html += '<p class="wbw-text">' + esc( tr( 'We looked at your shop page and found the product grid, so the filter can update it. Pick a spot; the preview shows it.' ) ) + '</p>';
		html += '<div class="wbw-cards" role="radiogroup" aria-label="' + esc( tr( 'Placement' ) ) + '">';
		cards.forEach( function ( c ) {
			var sel = state.place === c[ 0 ], locked = ! D.isPro && 'drawer' === c[ 0 ];
			html += '<button type="button" class="wbw-card-btn" role="radio" aria-checked="' + ( sel ? 'true' : 'false' ) + '"' + ( locked ? ' aria-disabled="true" disabled' : ' data-place="' + c[ 0 ] + '"' ) + '>' + placePic( c[ 0 ] ) + '<span class="wbw-card-btn__title"><span>' + esc( c[ 1 ] ) + '</span><span class="wbw-blue">' + esc( locked ? tr( 'Pro' ) : ( sel ? tr( 'Picked' ) : '' ) ) + '</span></span><span class="wbw-card-btn__text">' + esc( c[ 2 ] ) + '</span></button>';
		} );
		html += '</div>';
		html += gridBanner();
		if ( state.selectorTest && ! state.selectorTest.running && ! state.selectorTest.found ) {
			html += '<div class="wbw-selector"><label class="wbw-sr" for="wpfSelector">' + esc( tr( 'Product list selector' ) ) + '</label><input id="wpfSelector" class="wbw-input" type="text" value="' + esc( state.selector ) + '" data-selector="1" placeholder="ul.products"><button type="button" class="wbw-btn" data-act="retest">' + esc( tr( 'Run the check again' ) ) + '</button></div>';
		}
		html += buttons( 'place' );
		return html;
	}

	function speedRow( key, title, help ) {
		var isOn = key === 'index' ? true : !! state.speed[ key ];
		return '<div class="wbw-row"><div class="wbw-check' + ( isOn ? '' : ' wbw-check--todo' ) + '"><span aria-hidden="true">' + ( isOn ? '✓' : '' ) + '</span><div class="wbw-row__text"><p class="wbw-row__title">' + esc( title ) + '</p><p class="wbw-row__help">' + esc( help ) + '</p></div></div>' + ( key === 'index' ? tag( D.health && D.health.percent >= 95 ? tr( 'Fresh' ) : tr( 'Will rebuild on publish' ), D.health && D.health.percent >= 95 ? 'pass' : 'partial' ) : toggle( isOn, title, 'data-speed="' + key + '"' ) ) + '</div>';
	}
	function renderSpeed() {
		var html = kicker( tr( 'Step 6 of 7 · Set for you' ) );
		html += '<h1 class="wbw-h1">' + esc( tr( 'Fast and found by Google, from day one.' ) ) + '</h1>';
		html += '<p class="wbw-text">' + esc( D.classicMode ? tr( 'Five things, all on.' ) : tr( 'Six things, all on.' ) ) + ' ' + esc( tr( 'Each one says what it does. You can change them later in Speed and SEO.' ) ) + '</p>';
		html += '<div class="wbw-card wbw-speed-rows" style="gap:0">';
		if ( ! D.classicMode ) {
			html += speedRow( 'index', tr( 'Index fresh' ), tr( 'A ready list of every product\'s sizes, prices and stock, so counts answer in under 50 ms.' ) );
		}
		html += speedRow( 'wbw_cache_counts', tr( 'Counts from cache' ), tr( 'Counts are reused until a product changes.' ) );
		html += speedRow( 'wbw_clean_links', tr( 'Clean links' ), tr( 'Helper parameters stay out of the address bar.' ) );
		html += speedRow( 'canonical_links', tr( 'Canonical and noindex' ), tr( 'Filtered pages point Google to the plain page and ask not to be listed.' ) );
		html += speedRow( 'wbw_bot_limit', tr( 'Bot speed limit' ), tr( 'A crawler may load 30 filtered pages a minute. More than that waits.' ) );
		html += speedRow( 'wbw_allow_ai_shoppers', tr( 'Allow AI shoppers' ), tr( 'ChatGPT, Claude, Perplexity and Google\'s AI get a clean door, not every link combination.' ) );
		html += '</div>';
		html += '<p class="wbw-muted">' + esc( tr( 'Nothing here changes how your shop looks. It changes how fast it answers and what Google sees.' ) ) + '</p>';
		if ( D.classicMode ) {
			html += '<p class="wbw-muted">' + esc( tr( 'Classic mode is on: the index belongs to the 4.0 engine, so it starts when Classic mode is off.' ) ) + '</p>';
		}
		html += buttons( 'speed' );
		return html;
	}

	/**
	 * 4.1.3: where the filter shows, in the words of the placement picked in step 5 ("Shortcode or block" shows
	 * nowhere until the owner pastes it).
	 */
	function pagesWords() {
		return { shop: tr( 'your shop page' ), category: tr( 'your category pages' ), tag: tr( 'your tag pages' ) }[ state.display_on_page ] || tr( 'your shop and category pages' );
	}
	function placePhrase() {
		var btn = state.phone.button_text || tr( 'Filters' );
		return {
			sidebar: sprintf( tr( 'in the sidebar of %s' ), pagesWords() ),
			above: sprintf( tr( 'above the products on %s' ), pagesWords() ),
			drawer: sprintf( tr( 'behind a "%1$s" button on %2$s' ), btn, pagesWords() )
		}[ state.place ] || '';
	}
	function renderPublish() {
		var s = state.scan, names = enabledItems().map( function ( it ) {
			return it.name;
		} ), placeWords = { sidebar: tr( 'Placed in the shop sidebar' ), above: tr( 'Placed above the products' ), drawer: tr( 'Placed as a drawer on every screen' ), shortcode: tr( 'Shortcode or block, shows only where you put it' ) };
		var id = state.published ? state.published.id : null, byHand = state.place === 'shortcode';
		var shortcode = id ? '[wpf-filters id=' + id + ']' : '';
		var html = kicker( state.published ? ( byHand ? tr( 'Step 7 of 7 · Saved' ) : tr( 'Step 7 of 7 · Live' ) ) : tr( 'Step 7 of 7 · Ready' ) );
		if ( byHand ) {
			html += '<h1 class="wbw-h1">' + esc( state.published ? tr( 'Your filter is ready. Paste it where you want it.' ) : tr( 'Everything checks out. Publish when you are ready.' ) ) + '</h1>';
			html += '<p class="wbw-text">' + esc( state.published ? tr( 'It shows only where you paste this shortcode, or where you add the Product Filter block or Elementor widget.' ) : tr( 'Publishing saves the filter. It shows nowhere until you paste its shortcode or add its block. You get the shortcode here right after publishing.' ) ) + '</p>';
			if ( shortcode ) {
				html += '<div class="wbw-code"><span>' + esc( shortcode ) + '</span><button type="button" class="wbw-btn wbw-btn--xs" data-copy="' + esc( shortcode ) + '">' + esc( tr( 'Copy' ) ) + '</button></div>';
			}
		} else {
			html += '<h1 class="wbw-h1">' + esc( state.published ? sprintf( tr( 'Your filter is live %s.' ), placePhrase() ) : tr( 'Everything checks out. Publish when you are ready.' ) ) + '</h1>';
			html += '<p class="wbw-text">' + esc( state.published ? tr( 'Open Filters to edit it. To show it on another page too, use its shortcode or block.' ) : sprintf( tr( 'Publishing puts the filter %s. You can undo it from Filters, History, at any time.' ), placePhrase() ) ) + '</p>';
		}
		if ( ! state.published ) {
			html += '<div class="wbw-row wbw-row--card"><label class="wbw-label" for="wpfFilterName">' + esc( tr( 'Filter name' ) ) + '</label><input id="wpfFilterName" class="wbw-input" type="text" maxlength="120" value="' + esc( state.title ) + '" data-title="1" style="width:260px"></div>';
			html += '<p class="wbw-small">' + esc( tr( 'Only you see this name, on the Filters screen. Shoppers never see it.' ) ) + '</p>';
		}
		html += '<div class="wbw-card wbw-publish-list">';
		if ( state.published ) {
			html += '<div class="wbw-check"><span aria-hidden="true">✓</span><span>' + esc( sprintf( tr( 'Name: %s' ), state.title ) ) + '</span></div>';
		}
		html += '<div class="wbw-check"><span aria-hidden="true">✓</span><span>' + esc( sprintf( tr( 'Catalogue scanned: %1$s products, %2$s variations' ), num( s.products ), num( s.variations ) ) ) + '</span></div>';
		html += '<div class="wbw-check"><span aria-hidden="true">✓</span><span>' + esc( sprintf( tr( '%1$s filters chosen: %2$s' ), names.length, names.join( ', ' ) ) ) + '</span></div>';
		html += '<div class="wbw-check"><span aria-hidden="true">✓</span><span>' + esc( sprintf( tr( 'Looks good on a phone: %s' ), D.isPro ? ( state.phone.drawer ? tr( 'drawer on' ) : tr( 'drawer off' ) ) : tr( 'blocks stack' ) ) ) + '</span></div>';
		html += '<div class="wbw-check"><span aria-hidden="true">✓</span><span>' + esc( sprintf( state.selectorTest && state.selectorTest.found ? tr( '%1$s: product grid found (%2$s)' ) : tr( '%1$s: product grid set to %2$s' ), placeWords[ state.place ], state.selector ) ) + '</span></div>';
		html += '<div class="wbw-check"><span aria-hidden="true">✓</span><span>' + esc( sprintf( tr( 'Speed and SEO: %1$s, %2$s, %3$s, %4$s' ), D.classicMode ? tr( 'classic engine' ) : ( D.health && D.health.percent >= 95 ? tr( 'index fresh' ) : tr( 'index rebuilding' ) ), state.speed.wbw_cache_counts ? tr( 'cache on' ) : tr( 'cache off' ), state.speed.wbw_clean_links ? tr( 'clean links on' ) : tr( 'clean links off' ), state.speed.wbw_bot_limit ? tr( 'bots calm' ) : tr( 'bots free' ) ) ) + '</span></div>';
		html += '<div class="wbw-check' + ( state.published ? '' : ' wbw-check--todo' ) + '"><span aria-hidden="true">' + ( state.published ? '✓' : '6' ) + '</span><span>' + esc( tr( 'Published' ) ) + '</span></div>';
		if ( state.published && state.published.paused && state.published.paused.length ) {
			var names = state.published.paused.map( function ( f ) { return esc( f.title ); } ).join( ', ' );
			html += '<div class="wbw-check"><span aria-hidden="true">✓</span><span>' + ( state.published.paused.length === 1 ? sprintf( esc( tr( 'One page, one filter: we paused the older filter (%s) on the same pages. It still works where the shortcode is pasted. Undo from Filters, History.' ) ), names ) : sprintf( esc( tr( 'One page, one filter: we paused %1$s older filters (%2$s) on the same pages. They still work where the shortcode is pasted. Undo from Filters, History.' ) ), state.published.paused.length, names ) ) + '</span></div>';
		}
		html += '</div>';
		if ( state.published ) {
			html += '<div class="wbw-actions"><a class="wbw-btn wbw-btn--primary" href="' + esc( state.published.filters_link ) + '">' + esc( tr( 'Open Filters' ) ) + '</a><a class="wbw-btn" href="' + esc( state.published.edit_link ) + '">' + esc( tr( 'Open the builder' ) ) + '</a>' + ( byHand ? '' : '<a class="wbw-btn" href="' + esc( state.published.shop_url ) + '" target="_blank" rel="noopener">' + esc( tr( 'See it on the shop' ) ) + '</a>' ) + '</div>';
		} else {
			html += '<div class="wbw-actions"><button type="button" class="wbw-btn wbw-btn--primary" data-act="publish">' + esc( tr( 'Publish to my shop' ) ) + '</button><button type="button" class="wbw-btn" data-go="back">' + esc( tr( 'Back' ) ) + '</button><span class="wbw-live" id="wpfPublishMsg" aria-live="polite"></span></div>';
		}
		// 4.1.2: one Pro line once the filter is live (Free only).
		if ( state.published && D.pro && ! D.isPro ) {
			html += '<div class="wbw-card" style="box-shadow:inset 0 0 0 2px #F5B82E"><p class="wbw-label">' + esc( D.pro.title ) + ' <span style="display:inline-block;padding:1px 7px;border-radius:999px;background:#F5B82E;color:#171509;font-size:11px;font-weight:700">' + esc( D.pro.pill ) + '</span></p><p class="wbw-small">' + esc( D.pro.text ) + '</p><div class="wbw-actions"><a class="wbw-btn wbw-btn--primary" href="' + esc( D.pro.url ) + '" target="_blank" rel="noopener">' + esc( D.pro.get ) + '</a></div></div>';
		}
		html += '<div class="wbw-card wbw-card--ink wbw-first-week">' + icon( 'calendar', 24 ) + '<div><p class="wbw-label">' + esc( tr( 'Your first week card is scheduled' ) ) + '</p><p>' + esc( sprintf( tr( 'On %s we show what shoppers used and suggest the first small change, like "nobody used On sale, remove it?"' ), D.firstWeekDate ) ) + '</p></div></div>';
		// Right column content of the canvas sits in the preview pane on this step.
		paintPublishAside( id );
		return html;
	}
	function paintPublishAside( id ) {
		var shortcode = id ? '[wpf-filters id=' + id + ']' : '[wpf-filters id=…]';
		var aside = document.getElementById( 'wpfPublishAside' );
		if ( ! aside ) {
			aside = document.createElement( 'div' );
			aside.id = 'wpfPublishAside';
			aside.style.display = 'flex';
			aside.style.flexDirection = 'column';
			aside.style.gap = '16px';
			document.getElementById( 'wpfSetupPreview' ).parentNode.appendChild( aside );
			aside.className = 'wbw-setup__aside';
		}
		var byHand = state.place === 'shortcode';
		aside.innerHTML = '<div class="wbw-card">' + kicker( byHand ? tr( 'Put it on a page' ) : tr( 'Put it somewhere else too' ) ) + '<p class="wbw-small">' + esc( byHand ? tr( 'The filter shows only where you put it. Use one of these.' ) + ( id ? '' : ' ' + tr( 'The shortcode is ready once you publish.' ) ) : sprintf( tr( 'The filter is placed %s. For any other page, use one of these.' ), placePhrase() ) ) + '</p>'
			+ '<div class="wbw-code"><span>' + esc( shortcode ) + '</span><button type="button" class="wbw-btn wbw-btn--xs" data-copy="' + esc( shortcode ) + '"' + ( id ? '' : ' disabled' ) + '>' + esc( tr( 'Copy' ) ) + '</button></div>'
			+ '<div class="wbw-code"><span>' + esc( tr( 'Block: Product Filter' ) ) + '</span><button type="button" class="wbw-btn wbw-btn--xs" data-copy="Product Filter">' + esc( tr( 'Copy' ) ) + '</button></div>'
			+ '<div class="wbw-code"><span>' + esc( tr( 'Elementor: Product Filter widget' ) ) + '</span><span class="wbw-meta" style="font-weight:700">' + esc( tr( 'Drag it in' ) ) + '</span></div></div>'
			+ '<div class="wbw-card">' + kicker( tr( 'Speed and SEO, set for you' ) ) + '<div class="wbw-seo-grid">'
			+ ( D.classicMode ? '' : seoCell( true, D.health && D.health.percent >= 95 ? ( D.health.last_run ? sprintf( tr( 'Index fresh, %s' ), agoText( D.health.last_run ) ) : tr( 'Index fresh' ) ) : tr( 'Index rebuilding' ) ) )
			+ seoCell( state.speed.wbw_cache_counts, tr( 'Counts from cache' ) ) + seoCell( state.speed.wbw_clean_links, tr( 'Clean links' ) ) + seoCell( state.speed.canonical_links, tr( 'Canonical and noindex' ) ) + seoCell( state.speed.wbw_bot_limit, tr( 'Bot speed limit' ) ) + seoCell( state.speed.wbw_allow_ai_shoppers, tr( 'Allow AI shoppers' ) )
			+ '</div><a class="wbw-link wbw-link--ink" href="' + esc( D.speedUrl ) + '">' + esc( tr( 'Change these in Speed and SEO' ) ) + '</a></div>';
		aside.hidden = state.step !== 'publish';
		bindCopy( aside );
	}
	function seoCell( on, text ) {
		return '<div>' + tag( on ? tr( 'On' ) : tr( 'Off' ), on ? 'pass' : '' ) + esc( text ) + '</div>';
	}
	function agoText( ts ) {
		var m = Math.max( 1, Math.round( ( Date.now() / 1000 - ts ) / 60 ) );
		return m < 60 ? sprintf( tr( '%s min ago' ), m ) : sprintf( tr( '%s h ago' ), Math.round( m / 60 ) );
	}
	function bindCopy( el ) {
		Array.prototype.forEach.call( el.querySelectorAll( '[data-copy]' ), function ( b ) {
			b.addEventListener( 'click', function () {
				var t = b.getAttribute( 'data-copy' );
				if ( navigator.clipboard ) {
					navigator.clipboard.writeText( t );
				}
				b.textContent = tr( 'Copied' );
				setTimeout( function () {
					b.textContent = tr( 'Copy' );
				}, 1500 );
			} );
		} );
	}

	/* ---------------------------------------------------------------- events */

	function publish() {
		var msg = document.getElementById( 'wpfPublishMsg' ), btn = pane.querySelector( '[data-act="publish"]' );
		if ( btn ) {
			btn.disabled = true;
		}
		if ( msg ) {
			msg.textContent = tr( 'Publishing…' );
		}
		state.title = String( state.title || '' ).trim() || defaultTitle();
		post( 'woobewoo_pf_setup_publish', { choices: JSON.stringify( choices() ) } ).then( function ( res ) {
			if ( res && res.data && res.data.id ) {
				state.published = res.data;
				state.done.publish = true;
				// 4.1.3: a filter placed by shortcode is on no page yet, so the preview keeps the draft.
				if ( state.place !== 'shortcode' ) {
					if ( previewCtl ) {
						previewCtl.live( res.data.shop_url, state.draft ); // The open shop tab now shows the live filter.
					}
					state.previewUrl = res.data.shop_url;
					reloadFrame();
				}
				render();
				paintSteps();
			} else {
				throw new Error( res && res.errors ? res.errors.join( ' ' ) : 'error' );
			}
		} ).catch( function ( e ) {
			if ( msg ) {
				msg.textContent = e && e.message && e.message !== 'error' ? e.message : D.i18n.error;
			}
			if ( btn ) {
				btn.disabled = false;
			}
		} );
	}

	pane.addEventListener( 'click', onPaneClick );
	pane.addEventListener( 'input', onPaneInput );
	pane.addEventListener( 'change', onPaneChange );
	function onPaneClick( e ) {
		var t = e.target.closest( '[data-go],[data-block],[data-style],[data-phone],[data-place],[data-speed],[data-act]' );
		if ( ! t || ! pane.contains( t ) ) {
			return;
		}
		if ( t.hasAttribute( 'data-go' ) ) {
			var i = STEPS.indexOf( state.step );
			go( t.getAttribute( 'data-go' ) === 'next' ? STEPS[ Math.min( i + 1, STEPS.length - 1 ) ] : STEPS[ Math.max( i - 1, 0 ) ] );
			return;
		}
		if ( t.hasAttribute( 'data-block' ) ) {
			var key = t.getAttribute( 'data-block' );
			state.blocks[ key ] = ! state.blocks[ key ];
			setPane( renderFilters() );
			schedulePreview( false );
			return;
		}
		if ( t.hasAttribute( 'data-style' ) ) {
			state.style = t.getAttribute( 'data-style' );
			setPane( renderLook() );
			paintPreviewBar();
			schedulePreview( false );
			return;
		}
		if ( t.hasAttribute( 'data-phone' ) ) {
			var pk = t.getAttribute( 'data-phone' );
			state.phone[ pk ] = state.phone[ pk ] ? 0 : 1;
			setPane( renderPhone() );
			schedulePreview( true );
			return;
		}
		if ( t.hasAttribute( 'data-place' ) ) {
			state.place = t.getAttribute( 'data-place' );
			setPane( renderPlace() );
			schedulePreview( true );
			return;
		}
		if ( t.hasAttribute( 'data-speed' ) ) {
			var sk = t.getAttribute( 'data-speed' );
			state.speed[ sk ] = state.speed[ sk ] ? 0 : 1;
			setPane( renderSpeed() );
			return;
		}
		var act = t.getAttribute( 'data-act' );
		if ( act === 'publish' ) {
			publish();
		} else if ( act === 'retest' ) {
			var inp = pane.querySelector( '[data-selector]' );
			if ( inp ) {
				state.selector = inp.value.trim() || 'ul.products';
			}
			testSelector();
			setPane( renderPlace() );
		} else if ( act === 'rescan' ) {
			// Visibly reset the meter, then start over with force=1 (drops the cached scan).
			setPane( scanningPane() );
			paintMeter( 0 );
			D.progress = 0;
			setTimeout( function () {
				scan( true );
			}, 250 );
		}
	}
	function onPaneInput( e ) {
		if ( e.target.hasAttribute( 'data-phone-text' ) ) {
			state.phone.button_text = e.target.value;
			schedulePreview( true );
		}
		if ( e.target.hasAttribute( 'data-selector' ) ) {
			state.selector = e.target.value;
		}
		if ( e.target.hasAttribute( 'data-title' ) ) {
			state.title = e.target.value;
		}
	}
	function onPaneChange( e ) {
		if ( e.target.getAttribute( 'data-act' ) === 'store-type' ) {
			state.storeType = e.target.value;
			var seq = state.suggestSeq = ( state.suggestSeq || 0 ) + 1;
			post( 'woobewoo_pf_setup_suggest', { store_type: state.storeType } ).then( function ( res ) {
				// Two quick changes: only the answer for the kind now picked counts.
				if ( seq === state.suggestSeq && res && res.data && res.data.suggestions ) {
					state.suggestions = res.data.suggestions;
					state.blocks = {};
					start();
				}
			} );
		}
	}
	deviceButtons.forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			state.userPickedDevice = true;
		} );
	} );

	/* ---------------------------------------------------------------- boot */

	if ( state.scan && state.suggestions ) {
		start();
	} else {
		scan( false );
	}
} )();
