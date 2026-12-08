/* ApplyFilters PHP Upgrade Readiness admin screen. Plain JavaScript, no build step. */
( function () {
	'use strict';

	var data = window.afpcsData;
	var root = document.getElementById( 'afpcs-app' );
	if ( ! data || ! root ) {
		return;
	}

	var t = data.i18n;
	var state = data.state;
	var target = data.target;
	var selected = {};
	var busy = false; // A scan step request is in flight.
	var stopAsked = false;
	var failures = 0;
	var notice = '';
	var noticeIsError = false;
	var openId = '';

	// Preselect what the last scan covered, or else the active plugins and themes.
	var lastScan = ( state.progress.components || [] ).map( function ( c ) {
		return c.id;
	} );
	data.components.forEach( function ( c ) {
		if ( lastScan.length ? lastScan.indexOf( c.id ) !== -1 : c.active ) {
			selected[ c.id ] = true;
		}
	} );

	/* ---------- helpers ---------- */

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( value === null || value === undefined || value === false ) {
				return;
			}
			if ( key === 'text' ) {
				node.textContent = value;
			} else if ( key === 'class' ) {
				node.className = value;
			} else if ( key.indexOf( 'on' ) === 0 ) {
				node.addEventListener( key.slice( 2 ), value );
			} else {
				node.setAttribute( key, value === true ? '' : value );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child === null || child === undefined || child === false ) {
				return;
			}
			node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
		} );
		return node;
	}

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return text.replace( /%(\d)\$s/g, function ( m, n ) {
			return String( args[ n - 1 ] );
		} );
	}

	function number( n ) {
		return Number( n ).toLocaleString();
	}

	function post( action, params ) {
		var body = new FormData();
		body.append( 'action', 'afpcs_' + action );
		body.append( 'nonce', data.nonce );
		body.append( 'target', target );
		Object.keys( params || {} ).forEach( function ( key ) {
			var value = params[ key ];
			if ( Array.isArray( value ) ) {
				value.forEach( function ( v ) {
					body.append( key + '[]', v );
				} );
			} else {
				body.append( key, value );
			}
		} );
		return fetch( data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json().catch( function () {
					throw new Error( 'bad response' );
				} );
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					var error = new Error( ( json && json.data && json.data.message ) || t.error );
					error.fromServer = true;
					throw error;
				}
				return json.data;
			} );
	}

	function setNotice( text, isError ) {
		notice = text || '';
		noticeIsError = !! isError;
	}

	function status() {
		return state.progress.status;
	}

	/* ---------- scan control ---------- */

	function startScan() {
		var ids = Object.keys( selected ).filter( function ( id ) {
			return selected[ id ];
		} );
		setNotice( '' );
		openId = '';
		stopAsked = false;
		failures = 0;
		detailsCache = {};
		post( 'start', { ids: ids } )
			.then( function ( s ) {
				state = s;
				render();
				loop();
			} )
			.catch( function ( e ) {
				setNotice( e.message, true );
				render();
			} );
	}

	function loop() {
		if ( status() !== 'running' || busy ) {
			return;
		}
		if ( stopAsked ) {
			sendStop();
			return;
		}
		busy = true;
		post( 'step' )
			.then( function ( s ) {
				busy = false;
				failures = 0;
				setNotice( '' );
				state = s;
				render();
				if ( status() === 'running' ) {
					if ( s.waiting ) {
						// The background scan holds the turn: check again shortly.
						window.setTimeout( loop, 1500 );
					} else {
						loop();
					}
				} else if ( status() === 'done' ) {
					refresh();
				}
			} )
			.catch( function () {
				busy = false;
				failures++;
				if ( failures >= 4 ) {
					// Give up for now. The work done so far is saved on the server.
					setNotice( t.failed, true );
					sendStop();
					return;
				}
				setNotice( t.retrying, false );
				render();
				window.setTimeout( loop, 2000 * failures );
			} );
	}

	function askStop() {
		stopAsked = true;
		render();
		// A step in flight finishes first, then loop() sends the stop.
		if ( ! busy ) {
			sendStop();
		}
	}

	function sendStop() {
		post( 'stop' )
			.then( function ( s ) {
				stopAsked = false;
				state = s;
				render();
			} )
			.catch( function ( e ) {
				stopAsked = false;
				setNotice( e.message, true );
				render();
			} );
	}

	function resumeScan() {
		setNotice( '' );
		failures = 0;
		post( 'resume' )
			.then( function ( s ) {
				state = s;
				render();
				loop();
			} )
			.catch( function ( e ) {
				setNotice( e.message, true );
				render();
			} );
	}

	function clearScan() {
		post( 'clear' )
			.then( function ( s ) {
				state = s;
				openId = '';
				setNotice( '' );
				render();
			} )
			.catch( function ( e ) {
				setNotice( e.message, true );
				render();
			} );
	}

	function refresh() {
		return post( 'state' )
			.then( function ( s ) {
				state = s;
				render();
			} )
			.catch( function ( e ) {
				setNotice( e.message, true );
				render();
			} );
	}

	function changeTarget( value ) {
		target = value;
		openId = '';
		if ( status() === 'running' ) {
			render(); // Rows come with the next state after the scan.
			return;
		}
		refresh();
	}

	/* ---------- rendering ---------- */

	function render() {
		var focusedId = document.activeElement && document.activeElement.id;
		root.textContent = '';
		root.appendChild( setupCard() );
		if ( status() === 'running' || status() === 'stopped' || notice ) {
			root.appendChild( progressCard() );
		}
		if ( state.rows && state.rows.length ) {
			root.appendChild( resultsCard() );
		}
		if ( openId ) {
			loadDetails( openId );
		}
		if ( focusedId ) {
			var again = document.getElementById( focusedId );
			if ( again ) {
				again.focus();
			}
		}
	}

	function setupCard() {
		var running = status() === 'running';

		var select = el( 'select', {
			id: 'afpcs-target',
			onchange: function ( e ) {
				changeTarget( e.target.value );
			},
		} );
		data.targets.forEach( function ( v ) {
			var option = el( 'option', { value: v, text: 'PHP ' + v } );
			option.selected = v === target;
			select.appendChild( option );
		} );

		var count = Object.keys( selected ).filter( function ( id ) {
			return selected[ id ];
		} ).length;

		var pick = el( 'div', { class: 'afpcs-pick' } );
		data.components.forEach( function ( c ) {
			var box = el( 'input', {
				type: 'checkbox',
				id: 'afpcs-c-' + c.id,
				disabled: running,
				onchange: function ( e ) {
					selected[ c.id ] = e.target.checked;
					render();
				},
			} );
			box.checked = !! selected[ c.id ];
			pick.appendChild(
				el( 'label', { for: 'afpcs-c-' + c.id }, [
					box,
					el( 'span', {}, [
						c.name + ' ',
						el( 'span', {
							class: 'afpcs-meta',
							text:
								( c.type === 'theme' ? t.theme : t.plugin ) +
								( c.version ? ' ' + c.version : '' ) +
								' · ' +
								( c.active ? t.active : t.inactive ),
						} ),
					] ),
				] )
			);
		} );

		function pickLink( label, test ) {
			return el( 'button', {
				type: 'button',
				class: 'button-link',
				disabled: running,
				text: label,
				onclick: function () {
					data.components.forEach( function ( c ) {
						selected[ c.id ] = test( c );
					} );
					render();
				},
			} );
		}

		var hasScan = status() !== 'none';
		var startButton = el( 'button', {
			type: 'button',
			id: 'afpcs-start',
			class: 'button button-primary button-hero',
			disabled: running || count === 0,
			text: hasScan ? t.startNew : t.start,
			onclick: startScan,
		} );

		return el( 'div', { class: 'afpcs-card' }, [
			el( 'div', { class: 'afpcs-setup' }, [
				el( 'div', { class: 'afpcs-field' }, [
					el( 'label', { for: 'afpcs-target', text: t.checkFor } ),
					select,
				] ),
				el( 'p', { class: 'afpcs-php-now' }, [ t.yourPhp + ' ', el( 'strong', { text: data.phpVersion } ) ] ),
			] ),
			el( 'div', { class: 'afpcs-pick-head' }, [
				el( 'h3', { text: t.whatToScan } ),
				pickLink( t.selectActive, function ( c ) {
					return !! c.active;
				} ),
				pickLink( t.selectAll, function () {
					return true;
				} ),
				pickLink( t.selectNone, function () {
					return false;
				} ),
				el( 'span', { class: 'afpcs-count', text: count + ' ' + t.selected } ),
			] ),
			pick,
			el( 'div', { class: 'afpcs-actions' }, [
				startButton,
				hasScan && ! running
					? el( 'button', { type: 'button', class: 'button-link', text: t.clear, onclick: clearScan } )
					: null,
			] ),
			el( 'p', { class: 'afpcs-small', text: t.limits } ),
		] );
	}

	function progressCard() {
		var p = state.progress;
		var running = p.status === 'running';
		var share = 0;
		if ( p.total ) {
			var inner = p.files_total && ! p.listing ? p.file / p.files_total : 0;
			share = Math.min( 1, ( p.done + inner ) / p.total );
		}

		var line = el( 'p', { class: 'afpcs-status', 'aria-live': 'polite' } );
		if ( running && p.current ) {
			line.appendChild( document.createTextNode( t.scanning + ' ' ) );
			line.appendChild( el( 'strong', { text: p.current } ) );
			line.appendChild(
				document.createTextNode(
					p.listing
						? ', ' + format( t.listing, number( p.files_total ) )
						: p.files_total
						? ', ' + format( t.fileOf, number( p.file ), number( p.files_total ) )
						: ', ' + t.preparing
				)
			);
		}
		if ( p.total ) {
			line.appendChild(
				document.createTextNode( ( line.childNodes.length ? ' · ' : '' ) + format( t.doneOf, p.done, p.total ) )
			);
		}

		var hint = running && t.background ? el( 'p', { class: 'description', text: t.background } ) : null;

		var buttons = el( 'div', { class: 'afpcs-actions' } );
		if ( running ) {
			buttons.appendChild(
				el( 'button', {
					type: 'button',
					id: 'afpcs-stop',
					class: 'button',
					disabled: stopAsked,
					text: stopAsked ? t.stopping : t.stop,
					onclick: askStop,
				} )
			);
		} else if ( p.status === 'stopped' ) {
			buttons.appendChild(
				el( 'button', { type: 'button', id: 'afpcs-resume', class: 'button button-primary', text: t.resume, onclick: resumeScan } )
			);
		}

		return el( 'div', { class: 'afpcs-card' }, [
			p.total ? el( 'div', { class: 'afpcs-bar' }, [ el( 'span', { style: 'width:' + Math.round( share * 100 ) + '%' } ) ] ) : null,
			line,
			p.status === 'stopped' && ! notice ? el( 'div', { class: 'afpcs-notice', text: t.stoppedNote } ) : null,
			notice ? el( 'div', { class: 'afpcs-notice' + ( noticeIsError ? ' is-error' : '' ), role: 'alert', text: notice } ) : null,
			hint,
			buttons,
		] );
	}

	function verdict( row ) {
		if ( row.errors ) {
			return [ 'is-error', t.verdictError ];
		}
		if ( ! row.complete ) {
			return [ 'is-partial', t.verdictPartial ];
		}
		if ( row.warnings ) {
			return [ 'is-warning', t.verdictWarning ];
		}
		return [ 'is-clean', t.verdictClean ];
	}

	function resultsCard() {
		var rows = state.rows.slice().sort( function ( a, b ) {
			return b.errors - a.errors || b.warnings - a.warnings || a.name.localeCompare( b.name );
		} );

		var broken = 0;
		var warned = 0;
		var clean = 0;
		rows.forEach( function ( r ) {
			if ( r.errors ) {
				broken++;
			} else if ( r.warnings ) {
				warned++;
			} else if ( r.complete ) {
				clean++;
			}
		} );

		var body = el( 'tbody' );
		rows.forEach( function ( row ) {
			var v = verdict( row );
			var isOpen = openId === row.id;
			var hasDetails = row.errors || row.warnings || row.guarded || row.skipped;

			body.appendChild(
				el( 'tr', {}, [
					el( 'td', {}, [
						el( 'strong', { text: row.name } ),
						el( 'span', {
							class: 'afpcs-meta',
							text: ( row.type === 'theme' ? t.theme : t.plugin ) + ( row.version ? ' ' + row.version : '' ),
						} ),
					] ),
					el( 'td', {}, [ el( 'span', { class: 'afpcs-verdict ' + v[ 0 ], text: v[ 1 ] } ) ] ),
					el( 'td', { class: 'num hide-small', text: number( row.errors ) } ),
					el( 'td', { class: 'num hide-small', text: number( row.warnings ) } ),
					el( 'td', { class: 'num hide-small', text: number( row.guarded ) } ),
					el( 'td', {
						class: 'num hide-small',
						text: number( row.files_scanned ) + ( row.complete ? '' : ' / ' + number( row.files_total ) ),
					} ),
					el( 'td', { class: 'num' }, [
						hasDetails
							? el( 'button', {
									type: 'button',
									id: 'afpcs-toggle-' + row.id,
									class: 'button-link',
									'aria-expanded': isOpen ? 'true' : 'false',
									text: isOpen ? t.hide : t.show,
									onclick: function () {
										openId = isOpen ? '' : row.id;
										render();
									},
							  } )
							: null,
					] ),
				] )
			);

			if ( isOpen ) {
				body.appendChild(
					el( 'tr', { class: 'afpcs-details' }, [
						el( 'td', { colspan: '7', id: 'afpcs-details-' + row.id }, [ el( 'p', { text: t.loading } ) ] ),
					] )
				);
			}
		} );

		return el( 'div', { class: 'afpcs-card' }, [
			el( 'h2', { text: t.results + ' ' + state.target } ),
			state.stale ? el( 'div', { class: 'afpcs-notice', role: 'status', text: t.stale } ) : null,
			el( 'div', { class: 'afpcs-summary' }, [
				el( 'div', { class: 'afpcs-stat is-error' }, [ el( 'b', { text: number( broken ) } ), t.sumErrors ] ),
				el( 'div', { class: 'afpcs-stat is-warning' }, [ el( 'b', { text: number( warned ) } ), t.sumWarnings ] ),
				el( 'div', { class: 'afpcs-stat is-clean' }, [ el( 'b', { text: number( clean ) } ), t.sumClean ] ),
			] ),
			broken ? el( 'p', { class: 'afpcs-small', text: t.errorNote } ) : null,
			el( 'div', { class: 'afpcs-table-wrap' }, [ el( 'table', { class: 'afpcs-table' }, [
				el( 'thead', {}, [
					el( 'tr', {}, [
						el( 'th', { text: t.colName } ),
						el( 'th', { text: t.colResult } ),
						el( 'th', { class: 'num hide-small', text: t.colErrors } ),
						el( 'th', { class: 'num hide-small', text: t.colWarnings } ),
						el( 'th', { class: 'num hide-small', text: t.colGuarded } ),
						el( 'th', { class: 'num hide-small', text: t.colFiles } ),
						el( 'th', {} ),
					] ),
				] ),
				body,
			] ) ] ),
		] );
	}

	var detailsCache = {};

	function loadDetails( id ) {
		var key = id + '|' + target;
		if ( detailsCache[ key ] ) {
			fillDetails( id, detailsCache[ key ] );
			return;
		}
		post( 'details', { id: id } )
			.then( function ( d ) {
				detailsCache[ key ] = d;
				fillDetails( id, d );
			} )
			.catch( function ( e ) {
				var cell = document.getElementById( 'afpcs-details-' + id );
				if ( cell ) {
					cell.textContent = e.message;
				}
			} );
	}

	function fillDetails( id, d ) {
		var cell = document.getElementById( 'afpcs-details-' + id );
		if ( ! cell || openId !== id ) {
			return;
		}
		cell.textContent = '';

		var row = state.rows.filter( function ( r ) {
			return r.id === id;
		} )[ 0 ];
		if ( row && row.truncated ) {
			cell.appendChild( el( 'div', { class: 'afpcs-notice', text: t.truncated } ) );
		}

		if ( ! d.groups.length ) {
			cell.appendChild( el( 'p', { text: t.nothingFound } ) );
		}

		var shownGuardNote = false;
		d.groups.forEach( function ( g ) {
			if ( g.guarded && ! shownGuardNote ) {
				shownGuardNote = true;
				cell.appendChild( el( 'p', { class: 'afpcs-small', text: t.guardedNote } ) );
			}

			var tagClass = g.guarded ? 'is-guarded' : 'is-' + g.severity;
			var tagText = g.guarded ? t.tagGuarded : g.severity === 'error' ? t.tagError : t.tagWarning;

			var places = el( 'ul', { class: 'afpcs-places' } );
			g.items.forEach( function ( item ) {
				places.appendChild(
					el( 'li', {}, [
						el( 'code', { text: item.file + ':' + item.line } ),
						item.code ? el( 'span', { class: 'afpcs-code', text: item.code } ) : null,
					] )
				);
			} );

			cell.appendChild(
				el( 'div', { class: 'afpcs-group' }, [
					el( 'h4', {}, [
						el( 'span', { class: 'afpcs-tag ' + tagClass, text: tagText } ),
						g.title,
						el( 'span', {
							class: 'afpcs-since',
							text:
								( g.kind === 'removed' ? t.removedIn : t.deprecatedIn ) +
								' ' +
								g.since +
								' · ' +
								( g.items.length === 1 ? t.place : format( t.places, number( g.items.length ) ) ),
						} ),
					] ),
					g.fix ? el( 'p', { class: 'afpcs-fix' }, [ el( 'strong', { text: t.howToFix + ' ' } ), g.fix ] ) : null,
					places,
				] )
			);
		} );

		if ( d.skipped && d.skipped.length ) {
			var reasons = { too_large: t.skipTooLarge, low_memory: t.skipLowMemory, unreadable: t.skipUnreadable };
			var list = el( 'ul', { class: 'afpcs-places' } );
			d.skipped.forEach( function ( s ) {
				list.appendChild(
					el( 'li', {}, [ el( 'code', { text: s.file } ), ' (' + ( reasons[ s.reason ] || s.reason ) + ')' ] )
				);
			} );
			cell.appendChild(
				el( 'div', { class: 'afpcs-group' }, [ el( 'h4', { text: t.skippedTitle + ' (' + d.skipped.length + ')' } ), list ] )
			);
		}
	}

	render();

	// A scan left running (for example the tab was closed) carries on.
	if ( status() === 'running' ) {
		loop();
	}
} )();
