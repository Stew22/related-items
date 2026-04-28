<?php
/**
 * Determines which product categories are visible to the current user
 * based on their WordPress role (via the Members plugin) and their
 * CommerceBuild group assignment.
 *
 * ═══════════════════════════════════════════════════════════════════
 * ROLE VISIBILITY — Members plugin integration
 * ═══════════════════════════════════════════════════════════════════
 * This plugin detects the Members plugin (by Justin Tadlock) and reads
 * the role restrictions it stores on product_cat terms.
 *
 * Members stores allowed roles in term meta under the key:
 *   _members_access_roles  (array of role slugs)
 *
 * To set this on a category you can use Members' own UI, or in code:
 *   update_term_meta( $cat_id, '_members_access_roles', [ 'wholesale', 'subscriber' ] );
 *
 * If the Members plugin is NOT active the class falls back to its own
 * term meta key (_ri_allowed_roles) so the plugin still works without
 * Members.
 *
 * ═══════════════════════════════════════════════════════════════════
 * COMMERCEBUILD GROUP VISIBILITY
 * ═══════════════════════════════════════════════════════════════════
 * CommerceBuild group restrictions are stored in term meta:
 *   _ri_cb_groups  (array of CB group IDs/slugs)
 * Leave empty / unset → no CommerceBuild restriction.
 *
 * Because CommerceBuild is proprietary and closed-source, the user-meta
 * key it uses for a user's group is not publicly documented.  This class
 * tries three common key patterns and exposes filters to override them:
 *
 *   // Change the meta key
 *   add_filter( 'ri_commercebuild_group_meta_key', fn() => 'your_actual_key' );
 *
 *   // Or replace the whole lookup
 *   add_filter( 'ri_user_commercebuild_group', function( $group, $user_id ) {
 *       return my_cb_get_group( $user_id );
 *   }, 10, 2 );
 */

defined( 'ABSPATH' ) || exit;

class RI_Product_Visibility {

	/**
	 * Returns an array of product_cat term IDs the current user may see.
	 * An empty array means "no visible categories" → show nothing.
	 */
	public static function get_visible_category_ids(): array {
		$user    = wp_get_current_user();
		$all_ids = self::get_all_category_ids();

		if ( empty( $all_ids ) ) {
			return [];
		}

		$visible = [];
		foreach ( $all_ids as $cat_id ) {
			if ( self::user_can_see_category( (int) $cat_id, $user ) ) {
				$visible[] = (int) $cat_id;
			}
		}

		return $visible;
	}

	// -----------------------------------------------------------------------
	// Private helpers
	// -----------------------------------------------------------------------

	private static function get_all_category_ids(): array {
		$terms = get_terms( [
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'fields'     => 'ids',
		] );

		return is_wp_error( $terms ) ? [] : (array) $terms;
	}

	private static function user_can_see_category( int $cat_id, WP_User $user ): bool {
		return self::check_role_visibility( $cat_id, $user )
			&& self::check_cb_group_visibility( $cat_id, $user );
	}

	// -----------------------------------------------------------------------
	// Role-based visibility (Members plugin aware)
	// -----------------------------------------------------------------------

	/**
	 * Checks whether the user's role(s) permit viewing this category.
	 *
	 * Priority:
	 *  1. Members plugin term meta  (_members_access_roles)  — when Members is active
	 *  2. Fallback term meta        (_ri_allowed_roles)       — when Members is NOT active
	 *
	 * In either case: if no roles are saved on the term the category is
	 * considered unrestricted and visible to everyone.
	 */
	private static function check_role_visibility( int $cat_id, WP_User $user ): bool {
		$members_active = self::is_members_plugin_active();

		// Prefer Members' own meta key; fall back to ours.
		$meta_key      = $members_active ? '_members_access_roles' : '_ri_allowed_roles';
		$allowed_roles = get_term_meta( $cat_id, $meta_key, true );

		if ( empty( $allowed_roles ) || ! is_array( $allowed_roles ) ) {
			return true; // no restriction saved → visible to all
		}

		// Guest / logged-out users
		if ( ! $user->ID ) {
			// Members uses an empty string '' or 'public' for the guest pseudo-role
			return in_array( '', $allowed_roles, true )
				|| in_array( 'public', $allowed_roles, true )
				|| in_array( 'guest', $allowed_roles, true );
		}

		// Administrators always see everything
		if ( user_can( $user, 'manage_options' ) ) {
			return true;
		}

		foreach ( $allowed_roles as $role ) {
			if ( self::user_has_role( $user, $role ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether a user has a specific role.
	 * Uses Members' own function when available so any Members role extensions
	 * (multi-role, etc.) are respected automatically.
	 *
	 * @param WP_User $user
	 * @param string  $role  Role slug to test.
	 */
	private static function user_has_role( WP_User $user, string $role ): bool {
		// members_user_has_role() is the canonical function from the Members plugin.
		if ( function_exists( 'members_user_has_role' ) ) {
			return (bool) members_user_has_role( $user->ID, $role );
		}

		// Fallback for when Members is not active.
		return in_array( $role, (array) $user->roles, true );
	}

	/**
	 * Returns true when the Members plugin by Justin Tadlock is active.
	 * We check for the function rather than is_plugin_active() so this works
	 * even on mu-plugin setups.
	 */
	private static function is_members_plugin_active(): bool {
		return function_exists( 'members_user_has_role' )
			|| function_exists( 'members_plugin' )
			|| defined( 'MEMBERS_VERSION' );
	}

	// -----------------------------------------------------------------------
	// CommerceBuild group visibility
	// -----------------------------------------------------------------------

	/**
	 * CommerceBuild group check.
	 * Term meta key: _ri_cb_groups  (array of CB group IDs or slugs)
	 * No meta set → no CB restriction, visible to all.
	 */
	private static function check_cb_group_visibility( int $cat_id, WP_User $user ): bool {
		$allowed_groups = get_term_meta( $cat_id, '_ri_cb_groups', true );

		if ( empty( $allowed_groups ) || ! is_array( $allowed_groups ) ) {
			return true; // no CB restriction on this category
		}

		if ( ! $user->ID ) {
			return false; // guests never match a group restriction
		}

		$user_group = self::get_user_cb_group( $user->ID );

		if ( empty( $user_group ) ) {
			return false;
		}

		return in_array( $user_group, $allowed_groups, true );
	}

	/**
	 * Fetch the CommerceBuild group for a given user.
	 *
	 * Override the meta key via filter:
	 *   add_filter( 'ri_commercebuild_group_meta_key', fn() => 'my_key' );
	 *
	 * Or replace the whole lookup:
	 *   add_filter( 'ri_user_commercebuild_group', fn( $g, $id ) => my_fn( $id ), 10, 2 );
	 */
	public static function get_user_cb_group( int $user_id ): string {
		// Allow a full override of the value.
		$override = apply_filters( 'ri_user_commercebuild_group', null, $user_id );
		if ( null !== $override ) {
			return (string) $override;
		}

		// Try the meta key supplied via filter, then three common fallbacks.
		$meta_key = apply_filters( 'ri_commercebuild_group_meta_key', 'commercebuild_group' );
		$group    = get_user_meta( $user_id, $meta_key, true );

		if ( empty( $group ) ) {
			$group = get_user_meta( $user_id, 'cb_customer_group', true );
		}

		if ( empty( $group ) ) {
			$group = get_user_meta( $user_id, '_cb_group_id', true );
		}

		return (string) $group;
	}
}
