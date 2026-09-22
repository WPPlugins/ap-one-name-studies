/**
 * AP One-Name Studies - admin behaviour.
 *
 * 1. Keyboard-first occurrence entry: autofocus the name field, derive the
 *    standardised name from forenames + surname until the user edits it by
 *    hand; the page reload after save re-renders the form with sticky
 *    context fields already filled and focus back on the name.
 * 2. Import runner: when the mapping form has been submitted (run=1), hide
 *    it and pull the rows through admin-ajax in chunks so PHP time limits
 *    never truncate an import, updating the progress bar as it goes.
 */
( function () {
	'use strict';

	function initEntryForm() {
		var form = document.getElementById( 'aponst-occ-form' );
		if ( ! form ) {
			return;
		}

		var name      = document.getElementById( 'aponst-occ-name' );
		var forenames = document.getElementById( 'aponst-occ-forenames' );
		var surname   = document.getElementById( 'aponst-occ-surname' );
		var nameStd   = document.getElementById( 'aponst-occ-name-std' );

		if ( name ) {
			name.focus();
		}

		if ( forenames && surname && nameStd ) {
			var stdTouched = nameStd.value !== '';
			nameStd.addEventListener( 'input', function () {
				stdTouched = true;
			} );
			var derive = function () {
				if ( ! stdTouched ) {
					nameStd.value = ( forenames.value + ' ' + surname.value ).trim();
				}
			};
			forenames.addEventListener( 'input', derive );
			surname.addEventListener( 'input', derive );
		}
	}

	function initImportRunner() {
		var progress = document.getElementById( 'aponst-import-progress' );
		if ( ! progress ) {
			return;
		}
		var params = new URLSearchParams( window.location.search );
		if ( params.get( 'run' ) !== '1' ) {
			return;
		}

		var mapForm = document.getElementById( 'aponst-import-map-form' );
		if ( mapForm ) {
			mapForm.style.display = 'none';
		}
		progress.classList.remove( 'hidden' );

		var bar    = document.getElementById( 'aponst-import-bar' );
		var status = document.getElementById( 'aponst-import-status' );
		var ajax   = progress.getAttribute( 'data-ajax' );
		var job    = progress.getAttribute( 'data-job' );
		var nonce  = progress.getAttribute( 'data-nonce' );

		function fail( message ) {
			if ( status ) {
				status.textContent = message;
				status.style.color = '#b32d2e';
			}
		}

		function step() {
			var body = new URLSearchParams();
			body.set( 'action', 'aponst_import_chunk' );
			body.set( 'job', job );
			body.set( '_ajax_nonce', nonce );

			window.fetch( ajax, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body.toString()
			} ).then( function ( response ) {
				return response.json();
			} ).then( function ( payload ) {
				if ( ! payload || ! payload.success ) {
					fail( ( payload && payload.data && payload.data.error ) ? payload.data.error : 'Import failed - reload the page and try again.' );
					return;
				}
				var d   = payload.data;
				var pct = d.total ? Math.round( ( d.offset / d.total ) * 100 ) : 100;
				if ( bar ) {
					bar.value = pct;
				}
				if ( status ) {
					status.textContent = d.offset + ' / ' + d.total + ' rows (' + d.imported + ' imported, ' + d.skipped + ' skipped' + ( d.date_warns ? ', ' + d.date_warns + ' unreadable dates' : '' ) + ')';
				}
				if ( d.done ) {
					var summary = document.createElement( 'p' );
					summary.innerHTML = '<strong>Import complete.</strong> ' + d.imported + ' occurrences imported, ' + d.skipped + ' rows skipped (no name)' + ( d.date_warns ? ', ' + d.date_warns + ' dates stored as written but not readable for sorting' : '' ) + '.';
					progress.appendChild( summary );
					var link = document.createElement( 'p' );
					var url  = new URLSearchParams( window.location.search );
					link.innerHTML = '<a class="button button-primary" href="admin.php?page=aponst&view=study&study=' + encodeURIComponent( url.get( 'study' ) ) + '&tab=occurrences">View occurrences</a>';
					progress.appendChild( link );
				} else {
					step();
				}
			} ).catch( function () {
				fail( 'Network error during import - reload the page; already-imported rows are kept.' );
			} );
		}

		step();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initEntryForm();
		initImportRunner();
	} );
}() );
