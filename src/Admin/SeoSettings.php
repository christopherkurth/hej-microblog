<?php
/**
 * Tab "Search engines" on Settings → Microblog.
 *
 * Indexing defaults per post format (option hejmicroblog_robots) and of the
 * archives (option hejmicroblog_robots_archive). With SEOPress, a notice says
 * that the values are passed to SEOPress, and further notices show where
 * SEOPress settings contradict them. With another SEO plugin or Slim SEO, a
 * notice says what applies and what has to be set there. Source of the social
 * image (option hejmicroblog_social_image): a choice only with SEOPress (feature
 * "Social Networks") and Image Socialiser, a short explanation with SEOPress
 * alone, nothing without this feature.
 *
 * @package hej-microblog
 * @since   0.5.0
 * @since   1.0.0-beta.2 Own tab "Search engines", section without heading.
 *                       Social image only where it has an effect.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Admin;

use HejChris\HejMicroblog\Formats;
use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\Seo\ImageSocialiser;
use HejChris\HejMicroblog\Seo\Integration;
use HejChris\HejMicroblog\Seo\SeoPress;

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
	private const string SECTION = 'hejmicroblog_search_engines';

	/**
	 * ID prefix of the format selects.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string FIELD_PREFIX = 'hej-microblog-robots-';

	/**
	 * ID of the archive select.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string ARCHIVE_ID = 'hej-microblog-robots-archive';

	/**
	 * ID prefix of the social image radios.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string SOCIAL_PREFIX = 'hej-microblog-social-image-';

	/**
	 * Social image field: the choice of the source (SEOPress and Image Socialiser).
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string SOCIAL_CHOICE = 'choice';

	/**
	 * Social image field: only an explanation (SEOPress without Image Socialiser).
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string SOCIAL_INFO = 'info';

	/**
	 * Social image field: not shown (no SEOPress or its "Social Networks" off, so
	 * the option has no effect).
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string SOCIAL_NONE = 'none';

	/**
	 * Address of Image Socialiser, for the hint while it is not active.
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string IMAGE_SOCIALISER_URL = 'https://github.com/krafit/image-socialiser';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'hejmicroblog_settings_sections', array( self::class, 'add_section' ), 10, 3 );
	}

	/**
	 * Registers the settings, the section and its fields.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-beta.2 Only on the tab "Search engines" (parameter $tab).
	 *                     The social image setting only while its choice is shown.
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

		$social = self::social_image_mode();

		// options.php resets every option of the group that the request does
		// not contain. Registered only while the choice is shown, the stored
		// value survives saving the tab without it.
		if ( self::SOCIAL_CHOICE === $social ) {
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
		}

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

		if ( self::SOCIAL_NONE !== $social ) {
			add_settings_field(
				Options::SOCIAL_IMAGE,
				__( 'Social image', 'hej-microblog' ),
				array( self::class, 'render_social_image' ),
				(string) $page,
				self::SECTION
			);
		}
	}

	/**
	 * How the social image field appears.
	 *
	 * The social image is only output through the feature "Social Networks" of
	 * SEOPress, and only Image Socialiser gives the three options different effects.
	 *
	 * @since 1.0.0-beta.2
	 * @since 1.0.0-rc.1 Not shown while "Social Networks" is off.
	 *
	 * @return string self::SOCIAL_CHOICE, self::SOCIAL_INFO or self::SOCIAL_NONE.
	 */
	private static function social_image_mode(): string {
		if ( ! Integration::seopress_feature( 'social' ) ) {
			return self::SOCIAL_NONE;
		}

		return ImageSocialiser::active() ? self::SOCIAL_CHOICE : self::SOCIAL_INFO;
	}

	/**
	 * Renders the introduction and the notices about SEO plugins.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-rc.1 Names the active SEO plugin and says what applies next to it.
	 *
	 * @return void
	 */
	public static function render_intro(): void {
		$mode     = Integration::mode();
		$slim_seo = Integration::CORE === $mode && Integration::slim_seo_active();
		// Slim SEO unhooks the core sitemap, unless its own one is switched off.
		$slim_sitemap = $slim_seo && false === has_action( 'init', 'wp_sitemaps_get_server' );
		$intro        = array( __( 'Default indexing of micro posts per post format. Each micro post can override it in the editor sidebar “Microblog”.', 'hej-microblog' ) );

		// Only what is true next to the active SEO plugin.
		if ( $slim_sitemap ) {
			$intro[] = __( 'Micro posts set to “Noindex” get noindex in the robots tag.', 'hej-microblog' );
		} elseif ( Integration::OTHER !== $mode ) {
			$intro[] = __( 'Micro posts set to “Noindex” get noindex in the robots tag and are not listed in the sitemaps.', 'hej-microblog' );
		}

		printf( '<p>%s</p>', esc_html( implode( ' ', $intro ) ) );

		if ( Integration::SEOPRESS === $mode ) {
			self::notice( 'info', __( 'SEOPress is active: these values are passed to SEOPress, which outputs the robots tag and the sitemap. The SEOPress option “noindex” of a micro post also applies.', 'hej-microblog' ) );
		} elseif ( Integration::OTHER === $mode ) {
			self::notice( 'warning', self::other_plugin_text() );
		} elseif ( $slim_seo ) {
			$text = array( __( 'Slim SEO is active, and the indexing set on this page applies.', 'hej-microblog' ) );

			if ( $slim_sitemap ) {
				$text[] = __( 'The sitemap comes from Slim SEO and may also list micro posts set to noindex.', 'hej-microblog' );
			}

			$text[] = __( 'If you set noindex in Slim SEO, it applies even if “Index” is selected here.', 'hej-microblog' );

			self::notice( 'info', implode( ' ', $text ) );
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
	 * Returns the notice for the mode "other": what to set in the other SEO plugin.
	 *
	 * The selection of the sitemaps still applies to the core sitemap or, if
	 * SEOPress is active without "Titles & Metas", to its sitemap.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @return string Plain text.
	 */
	private static function other_plugin_text(): string {
		$plugins = Integration::other_plugins();
		$count   = count( $plugins );
		$names   = wp_sprintf( '%l', $plugins );

		if ( Integration::seopress_feature( 'xml-sitemap' ) ) {
			if ( 0 === $count ) {
				return __( 'Another SEO plugin sets the robots tag of micro posts. Set their indexing, titles and sitemap there. The settings on this page do not change the robots tag; they only apply to the sitemap of SEOPress. Your values stay saved.', 'hej-microblog' );
			}

			return sprintf(
				/* translators: %s: name of the SEO plugin, or a list of names. */
				_n(
					'%s is active. Set the indexing, titles and sitemap of micro posts there. The settings on this page do not change the robots tag while it is active; they only apply to the sitemap of SEOPress. Your values stay saved.',
					'%s are active. Set the indexing, titles and sitemap of micro posts there. The settings on this page do not change the robots tag while they are active; they only apply to the sitemap of SEOPress. Your values stay saved.',
					$count,
					'hej-microblog'
				),
				$names
			);
		}

		if ( 0 === $count ) {
			return __( 'Another SEO plugin sets the robots tag of micro posts. Set their indexing, titles and sitemap there. The settings on this page do not change the robots tag; they only apply to the WordPress sitemap, which SEO plugins usually replace with their own. Your values stay saved.', 'hej-microblog' );
		}

		return sprintf(
			/* translators: %s: name of the SEO plugin, or a list of names. */
			_n(
				'%s is active. Set the indexing, titles and sitemap of micro posts there. The settings on this page do not change the robots tag while it is active; they only apply to the WordPress sitemap, which SEO plugins usually replace with their own. Your values stay saved.',
				'%s are active. Set the indexing, titles and sitemap of micro posts there. The settings on this page do not change the robots tag while they are active; they only apply to the WordPress sitemap, which SEO plugins usually replace with their own. Your values stay saved.',
				$count,
				'hej-microblog'
			),
			$names
		);
	}

	/**
	 * Renders a notice inside the tab.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $type Notice type: info or warning.
	 * @param string $text Plain text.
	 * @return void
	 */
	private static function notice( string $type, string $text ): void {
		printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $text ) );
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
		echo '<table class="hej-microblog-robots" role="presentation"><tbody>';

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
	 * Renders the social image field.
	 *
	 * With SEOPress alone it only explains what happens and names Image
	 * Socialiser once; the stored value stays untouched (see add_section()).
	 *
	 * @since 0.5.0
	 * @since 1.0.0-beta.2 Choice only with Image Socialiser, otherwise a short explanation.
	 *
	 * @return void
	 */
	public static function render_social_image(): void {
		$mode = self::social_image_mode();

		if ( self::SOCIAL_INFO === $mode ) {
			printf(
				'<p>%1$s</p><p class="description">%2$s</p>',
				esc_html__( 'Micro posts use their first image, otherwise the default image of SEOPress.', 'hej-microblog' ),
				sprintf(
					/* translators: %s: link to the plugin Image Socialiser. */
					esc_html__( '%s (optional) can create images for micro posts without a photo.', 'hej-microblog' ),
					sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::IMAGE_SOCIALISER_URL ), esc_html__( 'Image Socialiser', 'hej-microblog' ) )
				)
			);
			return;
		}

		if ( self::SOCIAL_CHOICE !== $mode ) {
			return;
		}

		$value   = Options::social_image();
		$options = array(
			Options::SOCIAL_FIRST_IMAGE_THEN_PLUGIN => array(
				__( 'First image, then Image Socialiser', 'hej-microblog' ),
				__( 'Micro posts with an image use their first image. Micro posts without an image use the image of Image Socialiser, otherwise the SEOPress default.', 'hej-microblog' ),
			),
			Options::SOCIAL_FIRST_IMAGE             => array(
				__( 'First image', 'hej-microblog' ),
				__( 'Micro posts with an image use their first image. Micro posts without an image use the SEOPress default.', 'hej-microblog' ),
			),
			Options::SOCIAL_PLUGIN                  => array(
				__( 'Image Socialiser', 'hej-microblog' ),
				__( 'Every micro post uses the image of Image Socialiser.', 'hej-microblog' ),
			),
		);

		// Before the options: they name Image Socialiser, so say first what it is.
		printf(
			'<p class="description hej-microblog-field-intro" id="%1$sintro">%2$s <a href="%3$s">%4$s</a></p>',
			esc_attr( self::SOCIAL_PREFIX ),
			esc_html__( 'Image Socialiser creates a share image for every post: its text on a design you set up once.', 'hej-microblog' ),
			esc_url( admin_url( ImageSocialiser::SETTINGS_PAGE ) ),
			esc_html__( 'Open the Image Socialiser settings', 'hej-microblog' )
		);
		printf(
			'<fieldset aria-describedby="%1$sintro"><legend class="screen-reader-text">%2$s</legend>',
			esc_attr( self::SOCIAL_PREFIX ),
			esc_html__( 'Social image', 'hej-microblog' )
		);

		foreach ( $options as $option => $labels ) {
			$id = self::SOCIAL_PREFIX . str_replace( '_', '-', $option );

			printf(
				'<p class="hej-microblog-choice"><label for="%1$s"><input type="radio" name="%2$s" id="%1$s" value="%3$s" aria-describedby="%1$s-description"%4$s> %5$s</label><span class="description" id="%1$s-description">%6$s</span></p>',
				esc_attr( $id ),
				esc_attr( Options::SOCIAL_IMAGE ),
				esc_attr( $option ),
				checked( $value, $option, false ),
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
	 * Returns the notices about Image Socialiser (only called while it is active).
	 *
	 * @since 0.5.0
	 * @since 1.0.0-beta.2 No notice that it is not active: the choice is not shown then.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string}> Text, admin path of a link ('' for none), notice type.
	 */
	private static function social_image_notices(): array {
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
