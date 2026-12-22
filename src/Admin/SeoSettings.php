<?php
/**
 * Tab "Search engines" on Settings → Microblog.
 *
 * Indexing defaults per post format (option hej_micro_robots) and of the
 * archives (option hej_micro_robots_archive). With SEOPress, a notice says
 * that the values are passed to SEOPress, and further notices show where
 * SEOPress settings contradict them. Source of the social image (option
 * hej_micro_social_image) with notices about Image Socialiser.
 *
 * @package hej-microblog
 * @since   0.5.0
 * @since   1.0.0-beta.2 Own tab "Search engines", section without heading.
 */

declare(strict_types=1);

namespace HejChris\Microblog\Admin;

use HejChris\Microblog\Formats;
use HejChris\Microblog\Options;
use HejChris\Microblog\Output\PostData;
use HejChris\Microblog\Seo\ImageSocialiser;
use HejChris\Microblog\Seo\Integration;
use HejChris\Microblog\Seo\SeoPress;

defined( 'ABSPATH' ) || exit;

/**
 * Search engine settings.
 *
 * @since 0.5.0
 */
final class SeoSettings {

	/**
	 * ID of the section.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string SECTION = 'hej_micro_search_engines';

	/**
	 * ID prefix of the format selects.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string FIELD_PREFIX = 'hej-micro-robots-';

	/**
	 * ID of the archive select.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string ARCHIVE_ID = 'hej-micro-robots-archive';

	/**
	 * ID prefix of the social image radios.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string SOCIAL_PREFIX = 'hej-micro-social-image-';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'hej_microblog_settings_sections', array( self::class, 'add_section' ), 10, 3 );
	}

	/**
	 * Registers the settings, the section and its fields.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-beta.2 Only on the tab "Search engines" (parameter $tab).
	 *
	 * @param string $tab   Tab.
	 * @param string $page  Page slug.
	 * @param string $group Option group.
	 * @return void
	 */
	public static function add_section( $tab, $page, $group ): void {
		if ( SettingsPage::TAB_SEARCH !== $tab ) {
			return;
		}

		register_setting(
			(string) $group,
			Options::ROBOTS,
			array(
				'type'              => 'object',
				'default'           => array(),
				'sanitize_callback' => array( Options::class, 'sanitize_robots' ),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			(string) $group,
			Options::ROBOTS_ARCHIVE,
			array(
				'type'              => 'string',
				'default'           => Options::INDEX,
				'sanitize_callback' => array( Options::class, 'sanitize_robots_archive' ),
				'show_in_rest'      => false,
			)
		);

		register_setting(
			(string) $group,
			Options::SOCIAL_IMAGE,
			array(
				'type'              => 'string',
				'default'           => Options::SOCIAL_FIRST_IMAGE_THEN_PLUGIN,
				'sanitize_callback' => array( Options::class, 'sanitize_social_image' ),
				'show_in_rest'      => false,
			)
		);

		// No heading: the tab already says it.
		add_settings_section( self::SECTION, '', array( self::class, 'render_intro' ), (string) $page );
		add_settings_field(
			Options::ROBOTS,
			__( 'Micro posts', 'hej-microblog' ),
			array( self::class, 'render_formats' ),
			(string) $page,
			self::SECTION
		);
		add_settings_field(
			Options::ROBOTS_ARCHIVE,
			__( 'Archives', 'hej-microblog' ),
			array( self::class, 'render_archive' ),
			(string) $page,
			self::SECTION,
			array( 'label_for' => self::ARCHIVE_ID )
		);
		add_settings_field(
			Options::SOCIAL_IMAGE,
			__( 'Social image', 'hej-microblog' ),
			array( self::class, 'render_social_image' ),
			(string) $page,
			self::SECTION
		);
	}

	/**
	 * Renders the introduction and the SEOPress notices.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function render_intro(): void {
		printf(
			'<p>%s</p>',
			esc_html__( 'Whether search engines may index micro posts. “Noindex” is always output as “noindex, follow”; such micro posts are not listed in the sitemaps. Each micro post can override the default of its format in the editor sidebar “Microblog”.', 'hej-microblog' )
		);

		$mode = Integration::mode();

		if ( Integration::SEOPRESS === $mode ) {
			printf(
				'<div class="notice notice-info inline"><p>%s</p></div>',
				esc_html__( 'SEOPress is active: these values are passed to SEOPress, which outputs the robots tag and the sitemap. The SEOPress option “noindex” of a micro post also applies.', 'hej-microblog' )
			);
		} elseif ( Integration::OTHER === $mode ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'Another SEO plugin is active. HEJ Microblog outputs no robots tag; set the indexing of micro posts in that plugin. The core sitemap still lists only indexable micro posts.', 'hej-microblog' )
			);
		}

		foreach ( SeoPress::conflicts() as $notice ) {
			printf(
				'<div class="notice notice-warning inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html( $notice ),
				esc_url( admin_url( 'admin.php?page=seopress-titles' ) ),
				esc_html__( 'Open the SEOPress settings', 'hej-microblog' )
			);
		}
	}

	/**
	 * Renders one select per format.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function render_formats(): void {
		$robots  = Options::robots();
		$formats = array_merge( array( PostData::STANDARD ), Formats::available() );

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Default per post format', 'hej-microblog' ) . '</legend>';
		echo '<table class="hej-micro-robots" role="presentation"><tbody>';

		foreach ( $formats as $format ) {
			$id    = self::FIELD_PREFIX . $format;
			$label = PostData::STANDARD === $format ? __( 'Without format', 'hej-microblog' ) : Formats::label( $format );

			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td>',
				esc_attr( $id ),
				esc_html( $label )
			);
			self::select( Options::ROBOTS . '[' . $format . ']', $id, $robots[ $format ] ?? Options::NOINDEX );
			echo '</td></tr>';
		}

		echo '</tbody></table></fieldset>';
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Default for every format: noindex. Micro posts are short and often only make sense in context; index the formats that stand on their own.', 'hej-microblog' )
		);
	}

	/**
	 * Renders the select of the archives.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function render_archive(): void {
		self::select( Options::ROBOTS_ARCHIVE, self::ARCHIVE_ID, Options::robots_archive(), self::ARCHIVE_ID . '-description' );

		$archive = PostData::archive_url();

		printf(
			'<p class="description" id="%1$s-description">%2$s <code>%3$s</code></p>',
			esc_attr( self::ARCHIVE_ID ),
			esc_html__( 'The microblog archive and the format archives, e.g.', 'hej-microblog' ),
			esc_html( '' !== $archive ? $archive : '/' . Options::get_slug() . '/' )
		);
	}

	/**
	 * Renders the source of the social image and the Image Socialiser notices.
	 *
	 * Without Image Socialiser the options that use it are disabled; a hidden
	 * field keeps the stored value, because disabled radios are not sent.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function render_social_image(): void {
		$value   = Options::social_image();
		$active  = ImageSocialiser::active();
		$options = array(
			Options::SOCIAL_FIRST_IMAGE_THEN_PLUGIN => array(
				__( 'First image, then Image Socialiser', 'hej-microblog' ),
				__( 'Micro posts with an image use their first image. Micro posts without an image use the image of Image Socialiser, otherwise the SEOPress default.', 'hej-microblog' ),
				true,
			),
			Options::SOCIAL_FIRST_IMAGE             => array(
				__( 'First image', 'hej-microblog' ),
				__( 'Micro posts with an image use their first image. Micro posts without an image use the SEOPress default.', 'hej-microblog' ),
				false,
			),
			Options::SOCIAL_PLUGIN                  => array(
				__( 'Image Socialiser', 'hej-microblog' ),
				__( 'Every micro post uses the image of Image Socialiser.', 'hej-microblog' ),
				true,
			),
		);

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Social image', 'hej-microblog' ) . '</legend>';
		printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( Options::SOCIAL_IMAGE ), esc_attr( $value ) );

		foreach ( $options as $option => $labels ) {
			$id       = self::SOCIAL_PREFIX . str_replace( '_', '-', $option );
			$disabled = $labels[2] && ! $active;

			printf(
				'<p class="hej-micro-choice"><label for="%1$s"><input type="radio" name="%2$s" id="%1$s" value="%3$s" aria-describedby="%1$s-description"%4$s%5$s> %6$s</label><span class="description" id="%1$s-description">%7$s</span></p>',
				esc_attr( $id ),
				esc_attr( Options::SOCIAL_IMAGE ),
				esc_attr( $option ),
				checked( $value, $option, false ),
				disabled( $disabled, true, false ),
				esc_html( $labels[0] ),
				esc_html( $labels[1] )
			);
		}

		echo '</fieldset>';
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Used for og:image and twitter:image through SEOPress. An image set in the micro post in SEOPress always wins, then an image chosen in the micro post in Image Socialiser.', 'hej-microblog' )
		);

		foreach ( self::social_image_notices() as $notice ) {
			$link = '';

			if ( '' !== $notice[1] ) {
				$link = sprintf( ' <a href="%1$s">%2$s</a>', esc_url( admin_url( $notice[1] ) ), esc_html__( 'Open the Image Socialiser settings', 'hej-microblog' ) );
			}

			printf( '<div class="notice notice-%1$s inline"><p>%2$s%3$s</p></div>', esc_attr( $notice[2] ), esc_html( $notice[0] ), $link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link is escaped above.
		}
	}

	/**
	 * Returns the notices about Image Socialiser.
	 *
	 * @since 0.5.0
	 *
	 * @return array<int, array{0: string, 1: string, 2: string}> Text, admin path of a link ('' for none), notice type.
	 */
	private static function social_image_notices(): array {
		if ( ! ImageSocialiser::active() ) {
			return array(
				array( __( 'Image Socialiser is not active. Until it is, every option uses the first image of the micro post and otherwise the SEOPress default.', 'hej-microblog' ), '', 'info' ),
			);
		}

		$notices = array();

		if ( ! ImageSocialiser::enabled_for_micro() ) {
			$notices[] = array( __( 'Image Socialiser is active, but micro posts are not enabled there (Settings → Social Images → General → Post types). Until they are, every option uses the first image of the micro post and otherwise the SEOPress default.', 'hej-microblog' ), ImageSocialiser::SETTINGS_PAGE, 'warning' );
		} elseif ( Options::SOCIAL_FIRST_IMAGE === Options::social_image() ) {
			$notices[] = array( __( 'Image Socialiser still generates images for micro posts, but they are only used where an image was chosen in the micro post. Disable micro posts in Image Socialiser to skip the generation.', 'hej-microblog' ), ImageSocialiser::SETTINGS_PAGE, 'info' );
		}

		if ( ! ImageSocialiser::uses_seopress() ) {
			$notices[] = array( __( 'Image Socialiser does not output its images through SEOPress. HEJ Microblog leaves it alone; this setting only applies with SEOPress.', 'hej-microblog' ), '', 'warning' );
		}

		return $notices;
	}

	/**
	 * Renders an index/noindex select.
	 *
	 * @since 0.5.0
	 *
	 * @param string $name        Field name.
	 * @param string $id          Field ID.
	 * @param string $value       Current value.
	 * @param string $describedby Optional. ID of the description.
	 * @return void
	 */
	private static function select( string $name, string $id, string $value, string $describedby = '' ): void {
		printf(
			'<select name="%1$s" id="%2$s"%3$s><option value="%4$s"%5$s>%6$s</option><option value="%7$s"%8$s>%9$s</option></select>',
			esc_attr( $name ),
			esc_attr( $id ),
			'' !== $describedby ? ' aria-describedby="' . esc_attr( $describedby ) . '"' : '',
			esc_attr( Options::INDEX ),
			selected( $value, Options::INDEX, false ),
			esc_html__( 'Index', 'hej-microblog' ),
			esc_attr( Options::NOINDEX ),
			selected( $value, Options::NOINDEX, false ),
			esc_html__( 'Noindex', 'hej-microblog' )
		);
	}
}
