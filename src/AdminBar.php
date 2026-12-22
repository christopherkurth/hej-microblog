<?php
/**
 * Position of "Micro post" in the "+ New" menu of the admin bar.
 *
 * Core adds the menu on admin_bar_menu with priority 70. Afterwards the items
 * of new-content are read and added again: "Micro post" right after the item
 * hej_microblog_admin_bar_after (default new-post), all other items keep their
 * order.
 *
 * @package hej-microblog
 * @since   0.2.0
 */

declare(strict_types=1);

namespace HejChris\Microblog;

use WP_Admin_Bar;

defined( 'ABSPATH' ) || exit;

/**
 * Admin bar integration.
 *
 * @since 0.2.0
 */
final class AdminBar {

	/**
	 * ID of the parent node of the "+ New" menu.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const string PARENT = 'new-content';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_bar_menu', array( self::class, 'reorder_new_content' ), 80 );
	}

	/**
	 * Moves "Micro post" in the "+ New" menu.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $admin_bar Admin bar.
	 * @return void
	 */
	public static function reorder_new_content( $admin_bar ): void {
		if ( ! $admin_bar instanceof WP_Admin_Bar ) {
			return;
		}

		/**
		 * Filters the node of the "+ New" menu after which "Micro post" is shown.
		 *
		 * @since 0.2.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param string $after Node ID, default "new-post".
		 */
		$after = apply_filters( 'hej_microblog_admin_bar_after', 'new-post' );
		$own   = 'new-' . PostType::NAME;
		$nodes = $admin_bar->get_nodes();

		if ( ! is_string( $after ) || '' === $after || $own === $after || ! is_array( $nodes ) ) {
			return;
		}

		$children = array();

		foreach ( $nodes as $id => $node ) {
			if ( isset( $node->parent ) && self::PARENT === $node->parent ) {
				$children[ (string) $id ] = $node;
			}
		}

		if ( ! isset( $children[ $own ], $children[ $after ] ) ) {
			return;
		}

		$mine = $children[ $own ];
		unset( $children[ $own ] );

		$ordered = array();

		foreach ( $children as $id => $node ) {
			$ordered[ $id ] = $node;
			if ( $after === $id ) {
				$ordered[ $own ] = $mine;
			}
		}

		if ( array_keys( $ordered ) === array_keys( self::children_of( $nodes ) ) ) {
			return;
		}

		foreach ( array_keys( $ordered ) as $id ) {
			$admin_bar->remove_node( $id );
		}

		foreach ( $ordered as $node ) {
			$admin_bar->add_node( (array) $node );
		}
	}

	/**
	 * Returns the items of the "+ New" menu in their current order.
	 *
	 * @since 0.2.0
	 *
	 * @param array<string, object> $nodes All nodes of the admin bar.
	 * @return array<string, object>
	 */
	private static function children_of( array $nodes ): array {
		return array_filter(
			$nodes,
			static fn ( $node ): bool => isset( $node->parent ) && self::PARENT === $node->parent
		);
	}
}
