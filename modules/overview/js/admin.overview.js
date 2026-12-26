/**
 * Product Filter by WBW - Admin Overview JS
 *
 * @version 3.3.0
 *
 * @author woobewoo
 */

jQuery( document ).ready( function ( $ ) {

	$( '.wpfStarsRatingLine input' ).on( 'change', function () {
		var $this = $( this ),
			$block = $this.closest( '.wpf-overview-block-body' ),
			value = $this.val();
		if ( value === 5 ) {
			$( this ).sendFormWpf( {
				data: 'mod=overview&action=woobewoo_pf_rating',
				appendData: { wpfNonce: woobewoo_pf_admin_ajax_object.nonce, rate: 5 },
				noError: true,
				onSuccess: function ( res ) {
					wpfOverviewSubmitSuccess( $( '.wpfStarsRatingLine input' ), res );
					toeRedirect( 'https://wordpress.org/support/plugin/woo-product-filter/reviews/#new-post', true );
				}
			} );
			$block.find( '.wpf-overview-rating' ).addClass( 'wpf-overview-hidden' );
		} else {
			$block.find( '.wpf-overview-rating' ).removeClass( 'wpf-overview-hidden' );
		}
	} );

	$( '#wpfSubscribeSubmit' ).on( 'click', function () {
		var $button = $( this ),
			$email = $button.parent().find( 'input[name="wpf-email"]' ),
			email = $email.val();
		if ( email.length === 0 ) {
			$.sNotify( {
				'icon': 'fa fa-exclamation',
				'content': ' <span> ' + $email.attr( 'data-error' ) + '</span>',
				'delay': 2500
			} );
		} else {
			$( this ).sendFormWpf( {
				btn: $button,
				data: 'mod=overview&action=woobewoo_pf_subscribe',
				appendData: { wpfNonce: woobewoo_pf_admin_ajax_object.nonce, email: email },
				noError: true,
				onSuccess: function ( res ) {
					wpfOverviewSubmitSuccess( $button, res, true );
				}
			} );
		}
		return false;
	} );

	$( '#wpfContactSubmit' ).on( 'click', function () {
		var $button = $( this ),
			$form = $button.parent(),
			$email = $form.find( 'input[name="wpf-email"]' ),
			$desc = $form.find( 'textarea[name="wpf-desc"]' ),
			$uname = $form.find( 'input[name="wpf-name"]' ),
			$subject = $form.find( 'input[name="wpf-subject"]' ),
			email = $email.val();
		if ( email.length === 0 ) {
			$.sNotify( {
				'icon': 'fa fa-exclamation',
				'content': ' <span> ' + $email.attr( 'data-error' ) + '</span>',
				'delay': 2500
			} );
		} else if ( $desc.val().length === 0 ) {
			$.sNotify( {
				'icon': 'fa fa-exclamation',
				'content': ' <span> ' + $desc.attr( 'data-error' ) + '</span>',
				'delay': 2500
			} );
		} else {
			$( this ).sendFormWpf( {
				btn: $button,
				data: 'mod=overview&action=woobewoo_pf_contactus',
				appendData: {
					wpfNonce: woobewoo_pf_admin_ajax_object.nonce,
					email: email,
					desc: $desc.val(),
					name: $uname.val(),
					subject: $subject.val()
				},
				noError: true,
				onSuccess: function ( res ) {
					if ( !res[ 'errors' ][ 0 ] ) {
						$desc.val( '' );
						$email.val( '' );
						$subject.val( '' );
						$uname.val( '' );
					}
					wpfOverviewSubmitSuccess( $button, res, false );
				}
			} );
		}
		return false;
	} );

	$( '#wpfRatingSubmit' ).on( 'click', function () {
		var $button = $( this ),
			$block = $button.closest( '.wpf-overview-block' ),
			$email = $block.find( 'input[name="wpf-email"]' ),
			email = $email.val(),
			$problem = $block.find( 'input[name="wpf-problem"]' ),
			problem = $problem.val();
		if ( email.length === 0 ) {
			$.sNotify( {
				'icon': 'fa fa-exclamation',
				'content': ' <span> ' + $email.attr( 'placeholder' ) + '</span>',
				'delay': 2500
			} );
		} else if ( problem.length === 0 ) {
			$.sNotify( {
				'icon': 'fa fa-exclamation',
				'content': ' <span> ' + $problem.attr( 'placeholder' ) + '</span>',
				'delay': 2500
			} );
		} else {
			$( this ).sendFormWpf( {
				btn: $button,
				data: 'mod=overview&action=woobewoo_pf_rating',
				appendData: {
					wpfNonce: woobewoo_pf_admin_ajax_object.nonce,
					email: email,
					problem: problem,
					rate: $block.find( 'input[name="wpfStarInput"]:checked' ).val()
				},
				noError: true,
				onSuccess: function ( res ) {
					wpfOverviewSubmitSuccess( $button, res, true );
				}
			} );
		}
		return false;
	} );

	function wpfOverviewSubmitSuccess( $button, res, hidden ) {
		if ( !res.error ) {
			if ( hidden ) {
				$button.attr( 'disabled', 'disabled' );
				$button.closest( '.wpf-overview-block' ).addClass( 'wpf-overview-hidden' );
			}
			if ( res[ 'messages' ][ 0 ] ) {
				$.sNotify( {
					'icon': 'fa fa-check',
					'content': $( '<span/>' ).text( ' ' + wpfPlainText( res[ 'messages' ][ 0 ] ) ),
					'delay': 2500
				} );
			}
		} else {
			if ( res[ 'errors' ][ 0 ] ) {
				$.sNotify( {
					'icon': 'fa fa-exclamation',
					'content': $( '<span/>' ).text( ' ' + wpfPlainText( res[ 'errors' ][ 0 ] ) ),
					'delay': 2500
				} );
			}
		}
	}

} );


