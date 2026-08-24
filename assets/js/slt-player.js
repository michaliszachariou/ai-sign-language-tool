/**
 * AI Sign Language Tool — front-end player.
 *
 * No build step and no framework: this loads on every course page, so it stays
 * a single dependency-free file.
 *
 * @package AI_Sign_Language_Tool
 */
( function () {
	'use strict';

	var config = window.SLT_CONFIG;
	if ( ! config || ! config.languages || ! config.languages.length ) {
		return;
	}

	var STORAGE_KEY = 'slt_prefs';
	var i18n = config.i18n || {};

	/* ------------------------------------------------------------------ */
	/* Preferences                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Read stored preferences.
	 *
	 * Storage can throw in private windows and when the site blocks it for
	 * consent reasons, so every access is guarded.
	 *
	 * @return {Object} Stored preferences.
	 */
	function readPrefs() {
		try {
			return JSON.parse( window.localStorage.getItem( STORAGE_KEY ) ) || {};
		} catch ( error ) {
			return {};
		}
	}

	/**
	 * Persist preferences locally, and to the account when signed in.
	 *
	 * @param {Object} patch Values to merge in.
	 */
	function writePrefs( patch ) {
		var next = Object.assign( readPrefs(), patch );

		if ( ! consentBlocked() ) {
			try {
				window.localStorage.setItem( STORAGE_KEY, JSON.stringify( next ) );
			} catch ( error ) {
				/* Storage unavailable: the session still works, it just forgets. */
			}
		}

		if ( config.loggedIn ) {
			request( '/preference', { sl: next.sl || '', speed: next.speed || 1 } ).catch( function () {} );
		}
	}

	/**
	 * Whether cookie consent is required and not yet given.
	 *
	 * @return {boolean} True when storage must be avoided.
	 */
	function consentBlocked() {
		if ( ! config.consent || ! config.consent.required ) {
			return false;
		}
		if ( typeof window.cmplz_has_consent !== 'function' ) {
			return false;
		}
		return ! window.cmplz_has_consent( config.consent.category );
	}

	/* ------------------------------------------------------------------ */
	/* REST                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * POST to a plugin REST route.
	 *
	 * @param {string} route Route path, e.g. `/translate`.
	 * @param {Object} body  JSON body.
	 * @return {Promise<Object>} Parsed response.
	 */
	function request( route, body ) {
		return window.fetch( config.restUrl + route, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce
			},
			body: JSON.stringify( body )
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok ) {
					throw new Error( ( data && data.message ) || i18n.error );
				}
				return data;
			} );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Clip engine                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Plays a sequence of per-sign video clips back to back.
	 *
	 * Two video elements are used and swapped, so the next clip is already
	 * buffered when the current one ends. Signing that stutters between every
	 * sign is unreadable, and a single element cannot preload its own successor.
	 *
	 * @param {HTMLElement} mount Container element.
	 * @param {Object}      hooks Lifecycle callbacks.
	 * @constructor
	 */
	function ClipPlayer( mount, hooks ) {
		this.mount = mount;
		this.hooks = hooks || {};
		this.items = [];
		this.index = 0;
		this.speed = 1;
		this.playing = false;
		this.videos = [ this.createVideo(), this.createVideo() ];
		this.active = 0;

		mount.appendChild( this.videos[ 0 ] );
		mount.appendChild( this.videos[ 1 ] );
	}

	/**
	 * Build one of the two video elements.
	 *
	 * @return {HTMLVideoElement} Configured element.
	 */
	ClipPlayer.prototype.createVideo = function () {
		var video = document.createElement( 'video' );
		video.className = 'slt-video';
		video.setAttribute( 'playsinline', '' );
		video.setAttribute( 'muted', '' );
		video.setAttribute( 'preload', 'auto' );
		video.muted = true;
		video.hidden = true;
		return video;
	};

	/**
	 * Load a sequence without starting it.
	 *
	 * @param {Array} items Playable items.
	 */
	ClipPlayer.prototype.load = function ( items ) {
		this.stop();
		this.items = ( items || [] ).filter( function ( item ) {
			return item && item.video;
		} );
		this.index = 0;
		if ( this.items.length ) {
			this.preload( 0, 0 );
			this.videos[ 0 ].hidden = false;
		}
	};

	/**
	 * Point one video element at one item.
	 *
	 * @param {number} slot  Element index, 0 or 1.
	 * @param {number} index Item index.
	 */
	ClipPlayer.prototype.preload = function ( slot, index ) {
		var item = this.items[ index ];
		if ( ! item ) {
			return;
		}
		var video = this.videos[ slot ];
		if ( video.getAttribute( 'src' ) !== item.video ) {
			video.setAttribute( 'src', item.video );
			if ( item.poster ) {
				video.setAttribute( 'poster', item.poster );
			}
			video.load();
		}
	};

	/**
	 * Set playback rate.
	 *
	 * @param {number} speed Rate multiplier.
	 */
	ClipPlayer.prototype.setSpeed = function ( speed ) {
		this.speed = speed;
		this.videos.forEach( function ( video ) {
			video.playbackRate = speed;
		} );
	};

	/**
	 * Start or resume playback.
	 */
	ClipPlayer.prototype.play = function () {
		if ( ! this.items.length ) {
			return;
		}
		this.playing = true;
		this.step();
	};

	/**
	 * Play the item at the current index and queue the next.
	 */
	ClipPlayer.prototype.step = function () {
		var self = this;

		if ( ! this.playing ) {
			return;
		}

		if ( this.index >= this.items.length ) {
			this.playing = false;
			if ( this.hooks.onEnd ) {
				this.hooks.onEnd();
			}
			return;
		}

		var slot = this.active;
		var video = this.videos[ slot ];
		var other = this.videos[ 1 - slot ];

		this.preload( slot, this.index );
		this.preload( 1 - slot, this.index + 1 );

		video.hidden = false;
		other.hidden = true;
		video.playbackRate = this.speed;
		video.currentTime = 0;

		if ( this.hooks.onItem ) {
			this.hooks.onItem( this.items[ this.index ], this.index, this.items.length );
		}

		var advance = function () {
			video.removeEventListener( 'ended', advance );
			self.index++;
			self.active = 1 - slot;
			self.step();
		};

		video.addEventListener( 'ended', advance );

		var playback = video.play();
		if ( playback && playback.catch ) {
			playback.catch( function () {
				// Autoplay refused, or the file is missing: skip rather than stall.
				advance();
			} );
		}
	};

	/**
	 * Pause playback in place.
	 */
	ClipPlayer.prototype.pause = function () {
		this.playing = false;
		this.videos.forEach( function ( video ) {
			video.pause();
		} );
	};

	/**
	 * Stop and rewind.
	 */
	ClipPlayer.prototype.stop = function () {
		this.pause();
		this.index = 0;
	};

	/* ------------------------------------------------------------------ */
	/* SiGML engine                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Bridges to a JASigning/CWASA avatar when one has been configured.
	 *
	 * CWASA exposes a global `CWASA` object once its loader has run. It is not
	 * bundled here: the site owner supplies the loader URL and accepts the
	 * upstream licence terms.
	 *
	 * @param {HTMLElement} mount Container element.
	 * @param {Object}      hooks Lifecycle callbacks.
	 * @constructor
	 */
	function SigmlPlayer( mount, hooks ) {
		this.mount = mount;
		this.hooks = hooks || {};
		this.sentences = [];
		this.index = 0;
		this.ready = false;
		this.setup();
	}

	/**
	 * Insert the CWASA canvas and wait for its global to appear.
	 */
	SigmlPlayer.prototype.setup = function () {
		var self = this;

		var host = document.createElement( 'div' );
		host.className = 'slt-avatar CWASAAvatar';
		host.setAttribute( 'data-avsettings', 'avatar:' + ( config.sigml.avatar || 'anna' ) );
		this.mount.appendChild( host );

		if ( ! config.sigml.baseUrl ) {
			this.fail( 'no-loader' );
			return;
		}

		var attempts = 0;
		var poll = window.setInterval( function () {
			attempts++;
			if ( window.CWASA && typeof window.CWASA.playSiGMLText === 'function' ) {
				window.clearInterval( poll );
				self.ready = true;
				if ( self.hooks.onReady ) {
					self.hooks.onReady();
				}
			} else if ( attempts > 40 ) {
				window.clearInterval( poll );
				self.fail( 'timeout' );
			}
		}, 250 );
	};

	/**
	 * Report that the avatar could not start.
	 *
	 * @param {string} reason Failure reason.
	 */
	SigmlPlayer.prototype.fail = function ( reason ) {
		this.ready = false;
		if ( this.hooks.onError ) {
			this.hooks.onError( reason );
		}
	};

	/**
	 * Load sentences for performance.
	 *
	 * @param {Array} sentences Sentence blocks carrying `sigml`.
	 */
	SigmlPlayer.prototype.load = function ( sentences ) {
		this.sentences = ( sentences || [] ).filter( function ( sentence ) {
			return sentence && sentence.sigml;
		} );
		this.index = 0;
	};

	/**
	 * Playback rate is applied through CWASA's own speed control.
	 *
	 * @param {number} speed Rate multiplier.
	 */
	SigmlPlayer.prototype.setSpeed = function ( speed ) {
		if ( window.CWASA && typeof window.CWASA.setSpeed === 'function' ) {
			window.CWASA.setSpeed( speed );
		}
	};

	/**
	 * Perform the loaded sentences.
	 */
	SigmlPlayer.prototype.play = function () {
		if ( ! this.ready || ! this.sentences.length ) {
			return;
		}

		var document_ = this.sentences.map( function ( sentence ) {
			return sentence.sigml.replace( /<\?xml[^>]*\?>/i, '' ).replace( /<\/?sigml[^>]*>/gi, '' );
		} ).join( '\n' );

		window.CWASA.playSiGMLText( '<sigml>' + document_ + '</sigml>' );

		if ( this.hooks.onItem ) {
			this.hooks.onItem( null, 0, this.sentences.length );
		}
	};

	/**
	 * CWASA has no pause; stopping is the closest equivalent.
	 */
	SigmlPlayer.prototype.pause = function () {
		if ( window.CWASA && typeof window.CWASA.stopSiGML === 'function' ) {
			window.CWASA.stopSiGML();
		}
	};

	/**
	 * Stop playback.
	 */
	SigmlPlayer.prototype.stop = function () {
		this.pause();
		this.index = 0;
	};

	/* ------------------------------------------------------------------ */
	/* Panel                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * The player UI.
	 *
	 * @param {HTMLElement} root Root wrapper printed by PHP.
	 * @constructor
	 */
	function Panel( root ) {
		this.root = root;
		this.panel = root.querySelector( '.slt-panel' );
		this.launcher = root.querySelector( '.slt-launcher' );
		this.stage = root.querySelector( '.slt-stage__media' );
		this.status = root.querySelector( '.slt-stage__status' );
		this.playBtn = root.querySelector( '.slt-play' );
		this.replayBtn = root.querySelector( '.slt-replay' );
		this.speedInput = root.querySelector( '.slt-speed' );
		this.speedOut = root.querySelector( '.slt-speed__value' );
		this.languageSelect = root.querySelector( '.slt-language' );
		this.closeBtn = root.querySelector( '.slt-close' );
		this.glossLine = root.querySelector( '.slt-gloss' );
		this.glossValue = root.querySelector( '.slt-gloss__value' );
		this.sourceLine = root.querySelector( '.slt-source' );
		this.sourceValue = root.querySelector( '.slt-source__value' );
		this.reportBtn = root.querySelector( '.slt-report-open' );

		this.payload = null;
		this.lastText = '';
		this.open = false;

		var prefs = readPrefs();
		this.language = prefs.sl || config.current || config.languages[ 0 ].code;
		this.speed = prefs.speed || config.speed || 1;

		this.buildEngine();
		this.bind();
		this.syncControls();
	}

	/**
	 * Instantiate the configured engine.
	 */
	Panel.prototype.buildEngine = function () {
		var self = this;
		var hooks = {
			onItem: function ( item, index, total ) {
				self.announceProgress( item, index, total );
			},
			onEnd: function () {
				self.setPlaying( false );
				self.setStatus( '' );
			},
			onError: function ( reason ) {
				self.setStatus(
					'no-loader' === reason
						? i18n.error
						: i18n.error
				);
			}
		};

		this.engine = 'sigml' === config.engine
			? new SigmlPlayer( this.stage, hooks )
			: new ClipPlayer( this.stage, hooks );

		this.engine.setSpeed( this.speed );
	};

	/**
	 * Wire up controls.
	 */
	Panel.prototype.bind = function () {
		var self = this;

		if ( this.launcher ) {
			this.launcher.addEventListener( 'click', function () {
				if ( self.open ) {
					self.hide();
				} else {
					self.show();
					self.signPage();
				}
			} );
		}

		this.closeBtn.addEventListener( 'click', function () {
			self.hide();
		} );

		this.playBtn.addEventListener( 'click', function () {
			if ( self.playing ) {
				self.engine.pause();
				self.setPlaying( false );
			} else {
				self.engine.play();
				self.setPlaying( true );
			}
		} );

		this.replayBtn.addEventListener( 'click', function () {
			self.engine.stop();
			self.engine.play();
			self.setPlaying( true );
		} );

		this.speedInput.addEventListener( 'input', function () {
			self.speed = parseFloat( self.speedInput.value );
			self.engine.setSpeed( self.speed );
			self.speedOut.textContent = self.speed + '×';
			writePrefs( { speed: self.speed } );
		} );

		this.languageSelect.addEventListener( 'change', function () {
			self.language = self.languageSelect.value;
			writePrefs( { sl: self.language } );
			if ( self.lastText ) {
				self.translate( self.lastText );
			}
		} );

		if ( this.reportBtn ) {
			this.reportBtn.addEventListener( 'click', function () {
				self.openReport();
			} );
		}

		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && self.open ) {
				self.hide();
				if ( self.launcher ) {
					self.launcher.focus();
				}
			}
		} );
	};

	/**
	 * Reflect current state on the controls.
	 */
	Panel.prototype.syncControls = function () {
		this.languageSelect.value = this.language;
		this.speedInput.value = this.speed;
		this.speedOut.textContent = this.speed + '×';
	};

	/**
	 * Show the panel.
	 */
	Panel.prototype.show = function () {
		this.open = true;
		this.panel.hidden = false;
		this.root.classList.add( 'is-open' );
		if ( this.launcher ) {
			this.launcher.setAttribute( 'aria-expanded', 'true' );
		}
	};

	/**
	 * Hide the panel and stop playback.
	 */
	Panel.prototype.hide = function () {
		this.open = false;
		this.engine.stop();
		this.setPlaying( false );
		this.panel.hidden = true;
		this.root.classList.remove( 'is-open' );
		if ( this.launcher ) {
			this.launcher.setAttribute( 'aria-expanded', 'false' );
		}
	};

	/**
	 * Update the play button state.
	 *
	 * @param {boolean} playing Whether playback is running.
	 */
	Panel.prototype.setPlaying = function ( playing ) {
		this.playing = playing;
		this.playBtn.setAttribute( 'aria-label', playing ? i18n.pause : i18n.play );
		this.playBtn.classList.toggle( 'is-playing', playing );
	};

	/**
	 * Write to the live region.
	 *
	 * @param {string} message Status text.
	 */
	Panel.prototype.setStatus = function ( message ) {
		this.status.textContent = message || '';
	};

	/**
	 * Announce which sign is showing.
	 *
	 * @param {Object} item  Current item.
	 * @param {number} index Position.
	 * @param {number} total Sequence length.
	 */
	Panel.prototype.announceProgress = function ( item, index, total ) {
		if ( ! item ) {
			return;
		}
		this.setStatus( item.gloss + ' (' + ( index + 1 ) + '/' + total + ')' );
	};

	/**
	 * Translate and load a piece of text.
	 *
	 * @param {string} text Source text.
	 */
	Panel.prototype.translate = function ( text ) {
		var self = this;

		text = ( text || '' ).replace( /\s+/g, ' ' ).trim();
		if ( ! text ) {
			this.setStatus( i18n.nothing );
			return;
		}

		this.lastText = text;
		this.show();
		this.setStatus( i18n.loading );
		this.playBtn.disabled = true;
		this.replayBtn.disabled = true;
		this.engine.stop();

		request( '/translate', {
			text: text.slice( 0, config.maxChars ),
			sl: this.language,
			post_id: config.postId,
			locale: config.locale
		} ).then( function ( payload ) {
			self.render( payload );
		} ).catch( function ( error ) {
			self.setStatus( error.message || i18n.error );
		} );
	};

	/**
	 * Load a translation payload into the player.
	 *
	 * @param {Object} payload Translation payload.
	 */
	Panel.prototype.render = function ( payload ) {
		this.payload = payload;

		if ( this.glossValue && config.showGloss ) {
			this.glossValue.textContent = payload.gloss || '';
			this.glossLine.hidden = ! payload.gloss;
		}

		if ( this.sourceValue && config.showSource ) {
			this.sourceValue.textContent = payload.source_text || '';
			this.sourceLine.hidden = ! payload.source_text;
		}

		if ( this.reportBtn ) {
			this.reportBtn.disabled = false;
		}

		if ( 'sigml' === payload.type ) {
			this.engine.load( payload.sentences );
		} else {
			var items = [];
			( payload.sentences || [] ).forEach( function ( sentence ) {
				( sentence.items || [] ).forEach( function ( item ) {
					items.push( item );
				} );
			} );
			this.engine.load( items );
		}

		if ( ! payload.renderable ) {
			this.setStatus( i18n.noSigns );
			this.playBtn.disabled = true;
			this.replayBtn.disabled = true;
			return;
		}

		this.playBtn.disabled = false;
		this.replayBtn.disabled = false;
		this.setStatus( payload.unrenderable ? i18n.partial : '' );
		this.engine.play();
		this.setPlaying( true );
	};

	/**
	 * Sign the whole main content area.
	 */
	Panel.prototype.signPage = function () {
		var roots = document.querySelectorAll( config.selectors.root );
		var text = '';

		for ( var i = 0; i < roots.length; i++ ) {
			text = collectText( roots[ i ] );
			if ( text ) {
				break;
			}
		}

		if ( ! text ) {
			text = collectText( document.body );
		}

		this.translate( text );
	};

	/**
	 * Open the report form.
	 */
	Panel.prototype.openReport = function () {
		var self = this;

		if ( this.reportForm ) {
			this.reportForm.remove();
			this.reportForm = null;
			return;
		}

		var form = document.createElement( 'form' );
		form.className = 'slt-report';
		form.innerHTML =
			'<label class="slt-report__label">' + escapeHtml( i18n.reportReason ) + '</label>' +
			'<select class="slt-report__reason">' +
				'<option value="wrong_sign">' + escapeHtml( i18n.reasonWrong ) + '</option>' +
				'<option value="missing_sign">' + escapeHtml( i18n.reasonMissing ) + '</option>' +
				'<option value="wrong_order">' + escapeHtml( i18n.reasonOrder ) + '</option>' +
				'<option value="unclear">' + escapeHtml( i18n.reasonUnclear ) + '</option>' +
				'<option value="other">' + escapeHtml( i18n.reasonOther ) + '</option>' +
			'</select>' +
			'<textarea class="slt-report__comment" rows="3"></textarea>' +
			'<div class="slt-report__actions">' +
				'<button type="submit" class="slt-btn slt-btn--primary">' + escapeHtml( i18n.send ) + '</button>' +
				'<button type="button" class="slt-btn slt-report__cancel">' + escapeHtml( i18n.cancel ) + '</button>' +
			'</div>';

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			request( '/feedback', {
				sl: self.language,
				post_id: config.postId,
				source_text: self.payload ? self.payload.source_text : self.lastText,
				gloss: self.payload ? self.payload.gloss : '',
				reason: form.querySelector( '.slt-report__reason' ).value,
				comment: form.querySelector( '.slt-report__comment' ).value
			} ).then( function () {
				form.innerHTML = '<p class="slt-report__thanks">' + escapeHtml( i18n.reportSent ) + '</p>';
				window.setTimeout( function () {
					form.remove();
					self.reportForm = null;
				}, 2500 );
			} ).catch( function ( error ) {
				self.setStatus( error.message || i18n.error );
			} );
		} );

		form.querySelector( '.slt-report__cancel' ).addEventListener( 'click', function () {
			form.remove();
			self.reportForm = null;
		} );

		this.panel.appendChild( form );
		this.reportForm = form;
		form.querySelector( '.slt-report__reason' ).focus();
	};

	/* ------------------------------------------------------------------ */
	/* Triggers                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Escape text for insertion into markup.
	 *
	 * @param {string} value Raw text.
	 * @return {string} Escaped text.
	 */
	function escapeHtml( value ) {
		var span = document.createElement( 'span' );
		span.textContent = value || '';
		return span.innerHTML;
	}

	/**
	 * Read the visible text of an element, minus excluded descendants.
	 *
	 * @param {HTMLElement} element Container.
	 * @return {string} Collected text.
	 */
	function collectText( element ) {
		if ( ! element ) {
			return '';
		}

		var clone = element.cloneNode( true );
		var excluded = clone.querySelectorAll( config.selectors.exclude );

		for ( var i = 0; i < excluded.length; i++ ) {
			excluded[ i ].remove();
		}

		return ( clone.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}

	/**
	 * Mark every signable block and make it activatable.
	 *
	 * Blocks become buttons in the accessibility tree rather than clickable
	 * divs, so keyboard and screen reader users get the same affordance as a
	 * mouse user.
	 *
	 * @param {Panel} panel Player panel.
	 */
	function attachBlockTriggers( panel ) {
		var roots = document.querySelectorAll( config.selectors.root );
		var seen = [];

		for ( var r = 0; r < roots.length; r++ ) {
			var blocks = roots[ r ].querySelectorAll( config.selectors.block );

			for ( var b = 0; b < blocks.length; b++ ) {
				var block = blocks[ b ];

				if ( seen.indexOf( block ) !== -1 || block.closest( config.selectors.exclude ) ) {
					continue;
				}
				// Skip a block that only wraps other signable blocks: signing the
				// outer one would repeat everything inside it.
				if ( block.querySelector( config.selectors.block ) ) {
					continue;
				}
				if ( ! collectText( block ) ) {
					continue;
				}

				seen.push( block );
				markBlock( block, panel );
			}
		}
	}

	/**
	 * Turn one element into a sign trigger.
	 *
	 * @param {HTMLElement} block Target element.
	 * @param {Panel}       panel Player panel.
	 */
	function markBlock( block, panel ) {
		block.classList.add( 'slt-signable' );
		block.setAttribute( 'tabindex', '0' );
		block.setAttribute( 'role', 'button' );
		block.setAttribute( 'aria-label', i18n.signBlock + ': ' + collectText( block ).slice( 0, 80 ) );

		var activate = function ( event ) {
			// Never hijack a real link or control inside the block.
			if ( event.target.closest( 'a, button, input, select, textarea, [contenteditable]' ) ) {
				return;
			}
			event.preventDefault();
			panel.translate( collectText( block ) );
		};

		block.addEventListener( 'click', activate );
		block.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key || ' ' === event.key ) {
				activate( event );
			}
		} );
	}

	/**
	 * Show a floating button whenever the visitor selects text.
	 *
	 * @param {Panel} panel Player panel.
	 */
	function attachSelectionTrigger( panel ) {
		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'slt-selection-btn';
		button.textContent = i18n.signSelection;
		button.hidden = true;
		document.body.appendChild( button );

		var hide = function () {
			button.hidden = true;
		};

		button.addEventListener( 'mousedown', function ( event ) {
			// Keep the selection alive: a plain click would collapse it first.
			event.preventDefault();
		} );

		button.addEventListener( 'click', function () {
			var selection = window.getSelection();
			var text = selection ? selection.toString() : '';
			hide();
			panel.translate( text );
		} );

		document.addEventListener( 'mouseup', function () {
			window.setTimeout( function () {
				var selection = window.getSelection();
				var text = selection ? selection.toString().trim() : '';

				if ( ! text || text.length < 2 ) {
					hide();
					return;
				}

				var range = selection.getRangeAt( 0 ).getBoundingClientRect();
				button.hidden = false;
				button.style.top = ( window.scrollY + range.top - 44 ) + 'px';
				button.style.left = ( window.scrollX + range.left ) + 'px';
			}, 10 );
		} );

		document.addEventListener( 'scroll', hide, { passive: true } );
	}

	/**
	 * Wire up `[sign_language]` shortcode buttons.
	 *
	 * @param {Panel} panel Player panel.
	 */
	function attachInlineTriggers( panel ) {
		var triggers = document.querySelectorAll( '.slt-inline-trigger' );

		for ( var i = 0; i < triggers.length; i++ ) {
			( function ( trigger ) {
				trigger.addEventListener( 'click', function () {
					var language = trigger.getAttribute( 'data-slt-sl' );
					if ( language ) {
						panel.language = language;
						panel.syncControls();
					}
					panel.translate( trigger.getAttribute( 'data-slt-text' ) );
				} );
			} )( triggers[ i ] );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Boot                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Start the player once the DOM is ready.
	 */
	function boot() {
		var root = document.querySelector( '.slt-root' );
		if ( ! root ) {
			return;
		}

		var panel = new Panel( root );

		if ( config.triggers.block ) {
			attachBlockTriggers( panel );
		}
		if ( config.triggers.selection ) {
			attachSelectionTrigger( panel );
		}
		attachInlineTriggers( panel );

		window.SLT = { panel: panel };
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
