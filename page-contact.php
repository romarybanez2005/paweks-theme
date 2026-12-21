<?php
/**
 * Contact page (used for the page with the slug "contact").
 *
 * @package Custom_Theme
 */

$members  = custom_theme_contactable_members();
$status   = isset( $_GET['contact'] ) ? sanitize_key( wp_unslash( $_GET['contact'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$token    = isset( $_GET['ct'] ) ? sanitize_key( wp_unslash( $_GET['ct'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$selected = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : 'team'; // phpcs:ignore WordPress.Security.NonceVerification
$old      = array(
	'name'    => '',
	'email'   => '',
	'subject' => '',
	'message' => '',
);

if ( $token ) {
	$saved = get_transient( 'custom_theme_contact_' . $token );
	if ( is_array( $saved ) ) {
		$old = array_merge( $old, array_intersect_key( $saved, $old ) );
		delete_transient( 'custom_theme_contact_' . $token );
	}
}

$member_ids = wp_list_pluck( $members, 'ID' );
if ( 'team' !== $selected && ! in_array( absint( $selected ), $member_ids, true ) ) {
	$selected = 'team';
}

$message = custom_theme_contact_status_message( $status );

get_header();
?>

<main id="content" class="site-main">
	<section class="page-hero page-hero--compact">
		<span class="page-hero-orb" aria-hidden="true"></span>
		<div class="container">
			<div class="page-hero-inner reveal">
				<a class="back-link" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					<?php esc_html_e( 'Back to home', 'custom-theme' ); ?>
				</a>
				<span class="eyebrow"><?php esc_html_e( 'Contact', 'custom-theme' ); ?></span>
				<h1><?php esc_html_e( 'Get in touch with us', 'custom-theme' ); ?></h1>
				<p><?php esc_html_e( 'Message the whole team at once, or pick one member to talk to directly. Your message goes straight to their inbox.', 'custom-theme' ); ?></p>
			</div>
		</div>
	</section>

	<section class="section contact-section" id="contact-form">
		<div class="container">
			<?php if ( $message ) : ?>
				<div class="contact-notice contact-notice--<?php echo 'sent' === $status ? 'success' : 'error'; ?>" role="<?php echo 'sent' === $status ? 'status' : 'alert'; ?>">
					<?php echo esc_html( $message ); ?>
				</div>
			<?php endif; ?>

			<?php if ( ! $members ) : ?>
				<p class="contact-empty"><?php esc_html_e( 'The contact form is not set up yet. Add an email address to each team member in the dashboard.', 'custom-theme' ); ?></p>
			<?php else : ?>
				<form class="contact-form reveal" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="custom_theme_contact">
					<input type="hidden" name="ct_nonce" value="<?php echo esc_attr( wp_create_nonce( 'custom_theme_contact' ) ); ?>">
					<input type="hidden" name="ct_started" value="<?php echo esc_attr( time() ); ?>">
					<div class="contact-trap" aria-hidden="true">
						<label for="ct_website"><?php esc_html_e( 'Leave this empty', 'custom-theme' ); ?></label>
						<input type="text" id="ct_website" name="ct_website" tabindex="-1" autocomplete="off">
					</div>

					<fieldset class="contact-step">
						<legend><span class="contact-step-num">1</span><?php esc_html_e( 'Who do you want to contact?', 'custom-theme' ); ?></legend>

						<div class="recipient-grid">
							<label class="recipient-card recipient-card--team">
								<input type="radio" name="ct_to" value="team" <?php checked( $selected, 'team' ); ?>>
								<span class="recipient-avatars" aria-hidden="true">
									<?php foreach ( array_slice( $members, 0, 4 ) as $member ) : ?>
										<?php echo custom_theme_contact_avatar( $member ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
									<?php endforeach; ?>
								</span>
								<span class="recipient-text">
									<strong><?php esc_html_e( 'Whole team', 'custom-theme' ); ?></strong>
									<small>
										<?php
										/* translators: %d: number of members */
										echo esc_html( sprintf( _n( 'Sent to %d member', 'Sent to all %d members', count( $members ), 'custom-theme' ), count( $members ) ) );
										?>
									</small>
								</span>
								<span class="recipient-check" aria-hidden="true"></span>
							</label>

							<?php foreach ( $members as $member ) : ?>
								<?php $role = get_post_meta( $member->ID, '_team_role', true ); ?>
								<label class="recipient-card">
									<input type="radio" name="ct_to" value="<?php echo esc_attr( $member->ID ); ?>" <?php checked( $selected, (string) $member->ID ); ?>>
									<span class="recipient-avatars" aria-hidden="true">
										<?php echo custom_theme_contact_avatar( $member ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
									</span>
									<span class="recipient-text">
										<strong><?php echo esc_html( $member->post_title ); ?></strong>
										<small><?php echo esc_html( $role ? $role : __( 'Team member', 'custom-theme' ) ); ?></small>
									</span>
									<span class="recipient-check" aria-hidden="true"></span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>

					<fieldset class="contact-step">
						<legend><span class="contact-step-num">2</span><?php esc_html_e( 'Your message', 'custom-theme' ); ?></legend>

						<div class="contact-fields">
							<p class="contact-field">
								<label for="ct_name"><?php esc_html_e( 'Your name', 'custom-theme' ); ?></label>
								<input type="text" id="ct_name" name="ct_name" required maxlength="100" autocomplete="name" value="<?php echo esc_attr( $old['name'] ); ?>">
							</p>
							<p class="contact-field">
								<label for="ct_email"><?php esc_html_e( 'Your email', 'custom-theme' ); ?></label>
								<input type="email" id="ct_email" name="ct_email" required maxlength="150" autocomplete="email" value="<?php echo esc_attr( $old['email'] ); ?>">
							</p>
							<p class="contact-field contact-field--wide">
								<label for="ct_subject"><?php esc_html_e( 'Subject', 'custom-theme' ); ?></label>
								<input type="text" id="ct_subject" name="ct_subject" required maxlength="150" value="<?php echo esc_attr( $old['subject'] ); ?>">
							</p>
							<p class="contact-field contact-field--wide">
								<label for="ct_message"><?php esc_html_e( 'Message', 'custom-theme' ); ?></label>
								<textarea id="ct_message" name="ct_message" rows="7" required maxlength="5000"><?php echo esc_textarea( $old['message'] ); ?></textarea>
							</p>
						</div>
					</fieldset>

					<div class="contact-submit">
						<button type="submit" class="btn btn-primary">
							<?php esc_html_e( 'Send message', 'custom-theme' ); ?>
							<svg width="17" height="17" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
						</button>
						<small><?php esc_html_e( 'We only use your email to reply to you.', 'custom-theme' ); ?></small>
					</div>
				</form>
			<?php endif; ?>
		</div>
	</section>
</main>

<?php get_footer(); ?>
