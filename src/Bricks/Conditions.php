<?php
/**
 * Bricks element condition "Microblog: Post format".
 *
 * Compares the format of the current post (loop object in query loops,
 * preview post in the builder) with is / is not. "Standard" stands for
 * posts without a format.
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Bricks;

use HejChris\HejMicroblog\Formats;
use HejChris\HejMicroblog\Output\PostData;

defined( 'ABSPATH' ) || exit;

/**
 * Bricks conditions.
 *
 * @since 0.4.0
 */
final class Conditions {

	/**
	 * Name of the condition group.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string GROUP = 'hejmicroblog';

	/**
	 * Key of the condition.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string KEY = 'hejmicroblog_post_format';

	/**
	 * Adds the group "Microblog".
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $groups Condition groups.
	 * @return mixed
	 */
	public static function add_group( $groups ) {
		if ( ! is_array( $groups ) ) {
			return $groups;
		}

		$groups[] = array(
			'name'  => self::GROUP,
			'label' => _x( 'Microblog', 'Bricks group', 'hej-microblog' ),
		);

		return $groups;
	}

	/**
	 * Adds the condition "Post format".
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $options Condition options.
	 * @return mixed
	 */
	public static function add_options( $options ) {
		if ( ! is_array( $options ) ) {
			return $options;
		}

		$options[] = array(
			'key'     => self::KEY,
			'group'   => self::GROUP,
			'label'   => __( 'Post format', 'hej-microblog' ),
			'compare' => array(
				'type'        => 'select',
				'options'     => array(
					'==' => __( 'is', 'hej-microblog' ),
					'!=' => __( 'is not', 'hej-microblog' ),
				),
				'placeholder' => __( 'is', 'hej-microblog' ),
			),
			'value'   => array(
				'type'        => 'select',
				'options'     => self::format_options(),
				'placeholder' => __( 'Select', 'hej-microblog' ),
			),
		);

		return $options;
	}

	/**
	 * Evaluates the condition.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $result    Result of Bricks.
	 * @param mixed $key       Condition key.
	 * @param mixed $condition Condition (compare, value).
	 * @return mixed
	 */
	public static function filter_result( $result, $key, $condition ) {
		if ( self::KEY !== $key ) {
			return $result;
		}

		return self::check( is_array( $condition ) ? $condition : array() );
	}

	/**
	 * Checks the condition against the current post.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $condition Condition with compare (== or !=) and value (format slug or list).
	 * @return bool
	 */
	public static function check( array $condition ): bool {
		$post     = Integration::current_post();
		$format   = null === $post ? '' : PostData::format( $post );
		$required = $condition['value'] ?? '';
		$required = is_array( $required ) ? array_map( 'strval', $required ) : array( (string) $required );
		$matches  = '' !== $format && in_array( $format, $required, true );

		return ( $condition['compare'] ?? '==' ) === '!=' ? ! $matches : $matches;
	}

	/**
	 * Returns the selectable formats.
	 *
	 * @since 0.4.0
	 *
	 * @return array<string, string> Format slug => label.
	 */
	private static function format_options(): array {
		$options = array( PostData::STANDARD => _x( 'Standard', 'post format', 'hej-microblog' ) );

		foreach ( Formats::available() as $format ) {
			$options[ $format ] = Formats::label( $format );
		}

		return $options;
	}
}
