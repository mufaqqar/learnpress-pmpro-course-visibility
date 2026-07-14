<?php
/**
 * Plugin Name: LearnPress PMPro - Course Visibility
 * Description: Hide membership-only courses from non-members in LearnPress listings. Show "Subscribe" button on single course pages instead of enroll.
 * Version:     1.0.0
 * Requires:    learnpress, paid-memberships-pro, learnpress-paid-membership-pro
 * author : Mufaqar
 * author-url: http://mufaqar.com
 */

defined( 'ABSPATH' ) || exit;

/**
 * ============================================================
 *  PART 1: Add membership level selector to course edit screen
 * ============================================================
 */
add_action( 'add_meta_boxes', 'lp_pmpro_add_course_meta_box' );
function lp_pmpro_add_course_meta_box() {
	add_meta_box(
		'lp_pmpro_course_levels',
		__( 'Course Memberships', 'learnpress-paid-membership-pro' ),
		'lp_pmpro_course_meta_box_callback',
		'lp_course',
		'side',
		'default'
	);
}

function lp_pmpro_course_meta_box_callback( $post ) {
	wp_nonce_field( 'lp_pmpro_save_course_levels', 'lp_pmpro_course_levels_nonce' );

	$all_levels = lp_pmpro_get_all_levels();
	$selected   = get_post_meta( $post->ID, '_lp_pmpro_levels', false );

	if ( empty( $all_levels ) ) {
		echo '<p>' . esc_html__( 'No membership levels found. Create one in Memberships > Settings.', 'learnpress-paid-membership-pro' ) . '</p>';
		return;
	}
	?>
	<p><?php esc_html_e( 'Select which membership levels can access this course:', 'learnpress-paid-membership-pro' ); ?></p>
	<?php foreach ( $all_levels as $level ) : ?>
		<label style="display:block;margin-bottom:6px;">
			<input type="checkbox" name="_lp_pmpro_levels[]" value="<?php echo esc_attr( $level->id ); ?>"
				<?php checked( in_array( (string) $level->id, $selected, true ) ); ?>>
			<?php echo esc_html( $level->name ); ?>
		</label>
	<?php endforeach; ?>
	<p style="color:#666;font-style:italic;margin-top:8px;">
		<?php esc_html_e( 'Leave all unchecked for a public course.', 'learnpress-paid-membership-pro' ); ?>
	</p>
	<?php
}

add_action( 'save_post_lp_course', 'lp_pmpro_save_course_levels' );
function lp_pmpro_save_course_levels( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! isset( $_POST['lp_pmpro_course_levels_nonce'] ) || ! wp_verify_nonce( $_POST['lp_pmpro_course_levels_nonce'], 'lp_pmpro_save_course_levels' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	delete_post_meta( $post_id, '_lp_pmpro_levels' );

	if ( ! empty( $_POST['_lp_pmpro_levels'] ) && is_array( $_POST['_lp_pmpro_levels'] ) ) {
		$levels = array_map( 'intval', $_POST['_lp_pmpro_levels'] );
		foreach ( $levels as $level_id ) {
			add_post_meta( $post_id, '_lp_pmpro_levels', $level_id, false );
		}
	}
}

/**
 * ============================================================
 *  PART 2: Redirect non-members from course pages to the
 *          PMPro subscription / levels page
 * ============================================================
 */
add_action( 'template_redirect', 'lp_pmpro_redirect_non_members_from_course' );
function lp_pmpro_redirect_non_members_from_course() {
	if ( ! is_singular( 'lp_course' ) ) {
		return;
	}

	$course_id = get_queried_object_id();
	$course_levels = learn_press_pmpro_get_course_levels( $course_id );
	if ( empty( $course_levels ) ) {
		return;
	}

	$user_id = get_current_user_id();
	if ( $user_id && learn_press_pmpro_hasMembershipLevel( $course_levels, $user_id ) ) {
		return;
	}

	$levels_page_id = pmpro_getOption( 'levels_page_id' );
	if ( empty( $levels_page_id ) ) {
		return;
	}

	$redirect_url = add_query_arg(
		'course_id',
		$course_id,
		get_permalink( $levels_page_id )
	);

	wp_safe_redirect( $redirect_url );
	exit;
}

/**
 * ============================================================
 *  PART 3: Redirect non-logged-in users from courses archive
 *          to subscription page
 * ============================================================
 */
add_action( 'template_redirect', 'lp_pmpro_redirect_archive_for_guests' );
function lp_pmpro_redirect_archive_for_guests() {
	if ( ! is_post_type_archive( 'lp_course' ) && ! is_tax( 'course_category' ) && ! is_tax( 'course_tag' ) ) {
		return;
	}

	if ( is_user_logged_in() ) {
		return;
	}

	$levels_page_id = pmpro_getOption( 'levels_page_id' );
	if ( empty( $levels_page_id ) ) {
		return;
	}

	wp_safe_redirect( get_permalink( $levels_page_id ) );
	exit;
}

/**
 * ============================================================
 *  PART 4: Fix addon hooks that LP 4.4.2 no longer calls
 *          (the addon's _init_hooks() is silently skipped)
 * ============================================================
 */

// Add the "Buy Membership" button on single course pages
add_action( 'learn-press/course-buttons', 'lp_pmpro_fix_addon_add_buy_membership_button', 10 );

function lp_pmpro_fix_addon_add_buy_membership_button() {
	if ( ! isset( $GLOBALS['lpAddonPaidMembershipsPro'] ) ) {
		return;
	}
	$GLOBALS['lpAddonPaidMembershipsPro']->add_buy_membership_button();
}

// Fix external link for buy course
add_filter( 'learn-press/course-external-link', 'lp_pmpro_fix_addon_external_link_buy_course', 10, 2 );

function lp_pmpro_fix_addon_external_link_buy_course( $external_link_buy_course, $course_id ) {
	if ( ! isset( $GLOBALS['lpAddonPaidMembershipsPro'] ) ) {
		return $external_link_buy_course;
	}
	return $GLOBALS['lpAddonPaidMembershipsPro']->external_link_buy_course( $external_link_buy_course, $course_id );
}

// Fix purchase button text
add_filter( 'learn-press/purchase-course-button-text', 'lp_pmpro_fix_addon_purchase_button_text', 10, 2 );

function lp_pmpro_fix_addon_purchase_button_text( $purchase_text, $course_id ) {
	if ( ! isset( $GLOBALS['lpAddonPaidMembershipsPro'] ) ) {
		return $purchase_text;
	}
	return $GLOBALS['lpAddonPaidMembershipsPro']->learn_press_pmpro_purchase_button_text( $purchase_text, $course_id );
}

// Fix retake course button text
add_filter( 'learn-press/retake-course-button-text', 'lp_pmpro_fix_addon_retake_course_text', 10 );

function lp_pmpro_fix_addon_retake_course_text( $text ) {
	if ( ! isset( $GLOBALS['lpAddonPaidMembershipsPro'] ) ) {
		return $text;
	}
	return $GLOBALS['lpAddonPaidMembershipsPro']->retake_course_text_calback( $text );
}

// Enqueue frontend styles
add_action( 'wp_enqueue_scripts', 'lp_pmpro_fix_addon_frontend_enqueue_scripts' );

function lp_pmpro_fix_addon_frontend_enqueue_scripts() {
	if ( ! isset( $GLOBALS['lpAddonPaidMembershipsPro'] ) ) {
		return;
	}
	$GLOBALS['lpAddonPaidMembershipsPro']->frontend_enqueue_scripts();
}

// Load all levels on single course page
add_action( 'learn-press/content-single', 'lp_pmpro_fix_addon_get_all_levels', - 1 );

function lp_pmpro_fix_addon_get_all_levels() {
	if ( ! isset( $GLOBALS['lpAddonPaidMembershipsPro'] ) ) {
		return;
	}
	$GLOBALS['lpAddonPaidMembershipsPro']->get_pmpro_get_all_levels();
}

// Override PMPro page templates
add_filter( 'pmpro_pages_custom_template_path', 'lp_pmpro_fix_addon_custom_template_path', 10, 5 );

function lp_pmpro_fix_addon_custom_template_path( $default_templates, $page_name, $type, $where, $ext ) {
	if ( ! isset( $GLOBALS['lpAddonPaidMembershipsPro'] ) ) {
		return $default_templates;
	}
	return $GLOBALS['lpAddonPaidMembershipsPro']->learn_press_pmpro_pages_custom_template_path( $default_templates, $page_name, $type, $where, $ext );
}

// Register shortcode
add_shortcode( 'lp_pmpro_courses', 'lp_pmpro_fix_addon_levels_shortcode' );

function lp_pmpro_fix_addon_levels_shortcode() {
	if ( ! isset( $GLOBALS['lpAddonPaidMembershipsPro'] ) ) {
		return '';
	}
	ob_start();
	$GLOBALS['lpAddonPaidMembershipsPro']->learn_press_page_levels_short_code();
	return ob_get_clean();
}
