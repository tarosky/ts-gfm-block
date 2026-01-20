/**
 * Meta box JavaScript for GitHub sync functionality.
 */
( function( $ ) {
	'use strict';

	$( document ).ready( function() {
		var $syncButton = $( '#ts-gfm-sync-button' );
		var $spinner = $( '#ts-gfm-sync-spinner' );
		var $result = $( '#ts-gfm-sync-result' );
		var $statusContainer = $( '#ts-gfm-status-container' );
		var $checkStatus = $( '#ts-gfm-check-status' );

		// Sync button click handler.
		$syncButton.on( 'click', function( e ) {
			e.preventDefault();

			var postId = $( this ).data( 'post-id' );

			$syncButton.prop( 'disabled', true );
			$spinner.addClass( 'is-active' );
			$result.html( '<p>' + tsGfmSync.strings.syncing + '</p>' );

			$.ajax( {
				url: tsGfmSync.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ts_gfm_sync_post',
					nonce: tsGfmSync.nonce,
					post_id: postId
				},
				success: function( response ) {
					$spinner.removeClass( 'is-active' );
					$syncButton.prop( 'disabled', false );

					if ( response.success ) {
						$result.html(
							'<p class="ts-gfm-success">' +
							'<span class="dashicons dashicons-yes-alt"></span> ' +
							response.data.message +
							'</p>'
						);

						// Update status display.
						updateStatusDisplay( 'synced', new Date().toLocaleString() );

						// Reload page to show updated content.
						if ( response.data.updated ) {
							setTimeout( function() {
								window.location.reload();
							}, 1500 );
						}
					} else {
						$result.html(
							'<p class="ts-gfm-error">' +
							'<span class="dashicons dashicons-warning"></span> ' +
							response.data.message +
							'</p>'
						);
					}
				},
				error: function() {
					$spinner.removeClass( 'is-active' );
					$syncButton.prop( 'disabled', false );
					$result.html(
						'<p class="ts-gfm-error">' +
						'<span class="dashicons dashicons-warning"></span> ' +
						tsGfmSync.strings.syncError +
						'</p>'
					);
				}
			} );
		} );

		// Check status link click handler.
		$( document ).on( 'click', '#ts-gfm-check-status', function( e ) {
			e.preventDefault();

			var $link = $( this );
			var postId = $link.data( 'post-id' );
			var originalText = $link.text();

			$link.text( tsGfmSync.strings.checking );

			$.ajax( {
				url: tsGfmSync.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ts_gfm_get_status',
					nonce: tsGfmSync.nonce,
					post_id: postId
				},
				success: function( response ) {
					if ( response.success ) {
						updateStatusDisplay( response.data.status, response.data.synced_at );
					} else {
						$link.text( originalText );
						alert( response.data.message );
					}
				},
				error: function() {
					$link.text( originalText );
					alert( tsGfmSync.strings.syncError );
				}
			} );
		} );

		/**
		 * Update the status display in the meta box.
		 *
		 * @param {string} status    Status code.
		 * @param {string} syncedAt  Synced at timestamp or formatted string.
		 */
		function updateStatusDisplay( status, syncedAt ) {
			var html = '';
			var icon = '';
			var text = '';
			var className = 'ts-gfm-status ts-gfm-status-' + status;

			switch ( status ) {
				case 'synced':
					icon = 'yes-alt';
					text = tsGfmSync.strings.statusSynced;
					if ( syncedAt ) {
						var date = typeof syncedAt === 'number'
							? new Date( syncedAt * 1000 ).toLocaleString()
							: syncedAt;
						text += ' (' + date + ')';
					}
					break;
				case 'outdated':
					icon = 'warning';
					text = tsGfmSync.strings.statusOutdated;
					break;
				case 'not_found':
					icon = 'dismiss';
					text = tsGfmSync.strings.statusNotFound;
					break;
				default:
					return;
			}

			html = '<p class="' + className + '">' +
				'<span class="dashicons dashicons-' + icon + '"></span> ' +
				text +
				'</p>';

			$statusContainer.html( html );
		}
	} );
} )( jQuery );
