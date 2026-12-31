<?php
/**
 * Bricks hooks of HEJ Microblog.
 *
 * Loaded by HejChris\HejMicroblog\Bricks\Integration on after_setup_theme, only
 * if Bricks is active. Only hooks here; the logic lives in src/Bricks/.
 *
 * - Element condition "Microblog: Post format" (is / is not).
 * - Dynamic data tags of the group "Microblog" ({hejmicroblog_format} …).
 * - Details context (single or list) in the builder and template preview.
 * - format-<slug> and data-micro-format on query loop roots over micro posts
 *   and on "Post Content" rendering a micro post.
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

use HejChris\HejMicroblog\Bricks\Conditions;
use HejChris\HejMicroblog\Bricks\DynamicTags;
use HejChris\HejMicroblog\Bricks\FormatAttributes;
use HejChris\HejMicroblog\Bricks\Integration;

add_filter( 'bricks/conditions/groups', array( Conditions::class, 'add_group' ) );
add_filter( 'bricks/conditions/options', array( Conditions::class, 'add_options' ) );
add_filter( 'bricks/conditions/result', array( Conditions::class, 'filter_result' ), 10, 3 );

add_filter( 'bricks/dynamic_tags_list', array( DynamicTags::class, 'add_tags' ) );
add_filter( 'bricks/dynamic_data/render_tag', array( DynamicTags::class, 'render_tag' ), 20, 3 );
add_filter( 'bricks/dynamic_data/render_content', array( DynamicTags::class, 'render_content' ), 20, 3 );
add_filter( 'bricks/frontend/render_data', array( DynamicTags::class, 'render_content' ), 20, 2 );

add_filter( 'hejmicroblog_details_context', array( Integration::class, 'details_context' ), 10, 2 );

add_filter( 'bricks/element/set_root_attributes', array( FormatAttributes::class, 'filter_root_attributes' ), 10, 2 );
