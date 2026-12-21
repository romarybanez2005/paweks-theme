<?php
/**
 * Contact page: lets visitors email the whole team or one member.
 *
 * Member email addresses live in the `_team_email` post meta. The form only
 * sends a member's post ID, so recipients can't be swapped for other addresses.
 *
 * @package Custom_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Max messages one visitor (IP) may send per hour. */
const CUSTOM_THEME_CONTACT_LIMIT = 5;

/**
 * Send all site email through SMTP when it is configured in wp-config.php.
 *
 * Hostinger refuses to send mail from temporary *.hostingersite.com domains,
 * so the live site sends through a Gmail account instead. Add to wp-config.php:
 *
 *   define( 'CUSTOM_THEME_SMTP_USER', 'someone@gmail.com' );
 *   define( 'CUSTOM_THEME_SMTP_PASS', 'xxxx xxxx xxxx xxxx' ); // Google App Password
 *   // Optional: CUSTOM_THEME_SMTP_HOST (smtp.gmail.com), CUSTOM_THEME_SMTP_PORT (587).
 *
 * @param PHPMailer\PHPMailer\PHPMailer $mailer Mailer instance.
 */
function custom_theme_smtp( $mailer ) {
	if ( ! defined( 'CUSTOM_THEME_SMTP_USER' ) || ! defined( 'CUSTOM_THEME_SMTP_PASS' ) ) {
		return;
	}

	$mailer->isSMTP();
	$mailer->Host       = defined( 'CUSTOM_THEME_SMTP_HOST' ) ? CUSTOM_THEME_SMTP_HOST : 'smtp.gmail.com';
	$mailer->Port       = defined( 'CUSTOM_THEME_SMTP_PORT' ) ? (int) CUSTOM_THEME_SMTP_PORT : 587;
	$mailer->SMTPSecure = 465 === $mailer->Port ? 'ssl' : 'tls';
	$mailer->SMTPAuth   = true;
	$mailer->Username   = CUSTOM_THEME_SMTP_USER;
	$mailer->Password   = CUSTOM_THEME_SMTP_PASS;

	// Gmail only sends as the signed-in account; replies still go to the visitor via Reply-To.
	$mailer->setFrom( CUSTOM_THEME_SMTP_USER, $mailer->FromName, false );
}
add_action( 'phpmailer_init', 'custom_theme_smtp' );

/**
 * URL of the Contact page, optionally pre-selecting a recipient.
 *
 * @param int|string $to Team member post ID, 'team', or empty.
 * @return string
 */
function custom_theme_contact_url( $to = '' ) {
	$page = get_page_by_path( 'contact' );
	$url  = $page ? get_permalink( $page ) : home_url( '/#contact' );

	if ( $page && $to ) {
		$url = add_query_arg( 'to', rawurlencode( (string) $to ), $url );
	}

	return $url;
}

/**
 * Published team members that have an email address.
 *
 * @return WP_Post[]
 */
function custom_theme_contactable_members() {
	$members = get_posts( array(
		'post_type'      => 'team',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
	) );

	return array_values( array_filter( $members, function ( $member ) {
		return is_email( get_post_meta( $member->ID, '_team_email', true ) );
	} ) );
}

/**
 * Small round avatar (photo or initials) for a member.
 *
 * @param WP_Post $member Team member.
 * @return string Escaped HTML.
 */
function custom_theme_contact_avatar( $member ) {
	if ( has_post_thumbnail( $member ) ) {
		return get_the_post_thumbnail( $member, 'team-avatar', array(
			'class'   => 'recipient-avatar',
			'alt'     => '',
			'loading' => 'lazy',
		) );
	}

	return '<span class="recipient-avatar recipient-avatar--initials">' . esc_html( custom_theme_initials( $member->post_title ) ) . '</span>';
}

/**
 * Visitor IP, used only for the rate limit.
 *
 * @return string
 */
function custom_theme_contact_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
}

/**
 * Send the visitor back to the contact page with a status, keeping what they typed.
 *
 * @param string $status 'sent' or an error code.
 * @param array  $input  Submitted values to refill the form with.
 */
function custom_theme_contact_redirect( $status, $input = array() ) {
	$args = array( 'contact' => $status );

	if ( 'sent' !== $status && $input ) {
		$token = wp_generate_password( 12, false );
		set_transient( 'custom_theme_contact_' . $token, $input, 10 * MINUTE_IN_SECONDS );
		$args['ct'] = $token;
	}

	$to  = isset( $input['to'] ) ? $input['to'] : '';
	$url = add_query_arg( $args, custom_theme_contact_url( $to ) ) . '#contact-form';

	wp_safe_redirect( $url );
	exit;
}

/**
 * Handle the contact form POST.
 */
function custom_theme_handle_contact() {
	$field = function ( $key ) {
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security
	};

	$input = array(
		'to'      => sanitize_text_field( $field( 'ct_to' ) ),
		'name'    => sanitize_text_field( $field( 'ct_name' ) ),
		'email'   => sanitize_email( $field( 'ct_email' ) ),
		'subject' => sanitize_text_field( $field( 'ct_subject' ) ),
		'message' => sanitize_textarea_field( $field( 'ct_message' ) ),
	);

	if ( ! wp_verify_nonce( sanitize_text_field( $field( 'ct_nonce' ) ), 'custom_theme_contact' ) ) {
		custom_theme_contact_redirect( 'expired', $input );
	}

	// Bots fill the hidden "website" field and submit instantly; pretend it worked.
	$started = absint( $field( 'ct_started' ) );
	if ( '' !== $field( 'ct_website' ) || ( $started && time() - $started < 3 ) ) {
		custom_theme_contact_redirect( 'sent' );
	}

	if ( '' === $input['name'] || '' === $input['message'] || '' === $input['subject'] ) {
		custom_theme_contact_redirect( 'missing', $input );
	}

	if ( ! is_email( $input['email'] ) ) {
		custom_theme_contact_redirect( 'email', $input );
	}

	// Work out who receives it.
	$recipients = array();
	$to_label   = __( 'the whole team', 'custom-theme' );

	if ( 'team' === $input['to'] ) {
		foreach ( custom_theme_contactable_members() as $member ) {
			$recipients[] = get_post_meta( $member->ID, '_team_email', true );
		}
	} else {
		$member = get_post( absint( $input['to'] ) );
		$email  = $member ? get_post_meta( $member->ID, '_team_email', true ) : '';

		if ( $member && 'team' === $member->post_type && 'publish' === $member->post_status && is_email( $email ) ) {
			$recipients[] = $email;
			$to_label     = $member->post_title;
		}
	}

	if ( ! $recipients ) {
		custom_theme_contact_redirect( 'recipient', $input );
	}

	$rate_key = 'custom_theme_contact_rate_' . md5( custom_theme_contact_ip() );
	$count    = (int) get_transient( $rate_key );
	if ( $count >= CUSTOM_THEME_CONTACT_LIMIT ) {
		custom_theme_contact_redirect( 'limit', $input );
	}

	$brand   = custom_theme_brand_name();
	$subject = sprintf( '[%s] %s', $brand, $input['subject'] );
	$body    = implode( "\n", array(
		sprintf( __( 'New message from the %s website, sent to %s.', 'custom-theme' ), $brand, $to_label ),
		'',
		sprintf( __( 'Name: %s', 'custom-theme' ), $input['name'] ),
		sprintf( __( 'Email: %s', 'custom-theme' ), $input['email'] ),
		sprintf( __( 'Subject: %s', 'custom-theme' ), $input['subject'] ),
		'',
		$input['message'],
		'',
		'--',
		__( 'Reply to this email to answer the sender directly.', 'custom-theme' ),
	) );

	$reply_name = str_replace( array( '"', "\r", "\n" ), '', $input['name'] );
	$headers    = array(
		'Content-Type: text/plain; charset=UTF-8',
		sprintf( 'Reply-To: "%s" <%s>', $reply_name, $input['email'] ),
	);

	$from_name = function () use ( $brand ) {
		return $brand . ' Website';
	};
	add_filter( 'wp_mail_from_name', $from_name );
	$sent = wp_mail( $recipients, $subject, $body, $headers );
	remove_filter( 'wp_mail_from_name', $from_name );

	if ( ! $sent ) {
		custom_theme_contact_redirect( 'send', $input );
	}

	set_transient( $rate_key, $count + 1, HOUR_IN_SECONDS );
	custom_theme_contact_redirect( 'sent', array( 'to' => $input['to'] ) );
}
add_action( 'admin_post_nopriv_custom_theme_contact', 'custom_theme_handle_contact' );
add_action( 'admin_post_custom_theme_contact', 'custom_theme_handle_contact' );

/**
 * Message shown for each form status.
 *
 * @param string $status Status code from the URL.
 * @return string
 */
function custom_theme_contact_status_message( $status ) {
	$messages = array(
		'sent'      => __( 'Thanks! Your message was sent. We\'ll reply to the email you gave us.', 'custom-theme' ),
		'missing'   => __( 'Please fill in your name, a subject and your message.', 'custom-theme' ),
		'email'     => __( 'Please enter a valid email address so we can reply.', 'custom-theme' ),
		'recipient' => __( 'Please choose who you want to contact.', 'custom-theme' ),
		'expired'   => __( 'The form expired. Please try sending again.', 'custom-theme' ),
		'limit'     => __( 'You\'ve sent several messages already. Please try again in an hour.', 'custom-theme' ),
		'send'      => __( 'Sorry, the message could not be sent right now. Please try again later.', 'custom-theme' ),
	);

	return isset( $messages[ $status ] ) ? $messages[ $status ] : '';
}
