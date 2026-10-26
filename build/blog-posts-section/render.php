<?php
/**
 * Blog Posts Section — server-side render.
 *
 * Outputs a single wrapper div with data-attributes for the React
 * frontend to hydrate. No PHP-rendered HTML — React handles all output.
 *
 * A WP_Query always runs and the resolved posts are injected under
 * $attributes['_runtime']['posts'] before JSON-encoding.
 *
 * Post values are plain text / raw URLs (React escapes on output). The section
 * title/subtitle are RichText HTML and are run through wp_kses() with a small
 * inline allowlist BEFORE encoding. The whole payload is encoded with
 * wp_json_encode() + esc_attr(). Only published, non-password-protected
 * posts of public post types are ever listed.
 *
 * @package SectionCollection
 */

// Bail if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Only public post types may be listed (never attachments, private or internal types).
$bpsc_post_type     = sanitize_key( $attributes['query']['postType'] ?? 'post' );
$bpsc_post_type_obj = post_type_exists( $bpsc_post_type ) ? get_post_type_object( $bpsc_post_type ) : null;
if ( ! $bpsc_post_type_obj || empty( $bpsc_post_type_obj->public ) || 'attachment' === $bpsc_post_type ) {
	$bpsc_post_type = 'post';
}

$bpsc_query_args = array(
	'post_type'           => $bpsc_post_type,
	'posts_per_page'      => min( 24, max( 1, intval( $attributes['query']['postCount'] ?? 6 ) ) ),
	'orderby'             => in_array(
		$attributes['query']['orderBy'] ?? 'date',
		array( 'date', 'title', 'modified', 'rand' ),
		true
	) ? $attributes['query']['orderBy'] : 'date',
	'order'               => strtoupper( $attributes['query']['order'] ?? 'DESC' ) === 'ASC' ? 'ASC' : 'DESC',
	'post_status'         => 'publish',
	'has_password'        => false,
	'ignore_sticky_posts' => true,
);

$bpsc_query           = new WP_Query( $bpsc_query_args );
$bpsc_open_in_new_tab = ! empty( $attributes['query']['openInNewTab'] );
$bpsc_resolved_posts  = array();

while ( $bpsc_query->have_posts() ) {
	$bpsc_query->the_post();
	$bpsc_post_id   = get_the_ID();
	$bpsc_thumb_id  = get_post_thumbnail_id( $bpsc_post_id );
	$bpsc_thumb_url = $bpsc_thumb_id ? wp_get_attachment_image_url( $bpsc_thumb_id, 'large' ) : '';
	$bpsc_thumb_alt = $bpsc_thumb_id ? get_post_meta( $bpsc_thumb_id, '_wp_attachment_image_alt', true ) : '';

	// Primary category — first term from the first taxonomy registered for the post type.
	$bpsc_category_name = '';
	$bpsc_taxonomies    = get_object_taxonomies( get_post_type(), 'names' );
	foreach ( $bpsc_taxonomies as $bpsc_tax ) {
		$bpsc_terms = get_the_terms( $bpsc_post_id, $bpsc_tax );
		if ( ! empty( $bpsc_terms ) && ! is_wp_error( $bpsc_terms ) ) {
			// Plain text: React escapes on output, so decode entities here (no case change).
			$bpsc_category_name = wp_specialchars_decode( $bpsc_terms[0]->name, ENT_QUOTES );
			break;
		}
	}

	$bpsc_author_id   = get_post_field( 'post_author', $bpsc_post_id );
	$bpsc_excerpt_raw = html_entity_decode( wp_strip_all_tags( get_the_excerpt() ), ENT_QUOTES, 'UTF-8' );
	$bpsc_author_name = html_entity_decode( (string) get_the_author_meta( 'display_name', $bpsc_author_id ), ENT_QUOTES, 'UTF-8' );

	// Estimated reading time at ~200 words per minute.
	$bpsc_words     = preg_split( '/\s+/u', trim( wp_strip_all_tags( (string) get_post_field( 'post_content', $bpsc_post_id ) ) ), -1, PREG_SPLIT_NO_EMPTY );
	$bpsc_minutes   = is_array( $bpsc_words ) && $bpsc_words ? max( 1, (int) ceil( count( $bpsc_words ) / 200 ) ) : 0;
	$bpsc_read_time = $bpsc_minutes
		/* translators: %d: estimated minutes needed to read the post. */
		? sprintf( _n( '%d min read', '%d min read', $bpsc_minutes, 'section-collection' ), $bpsc_minutes )
		: '';

	$bpsc_resolved_posts[] = array(
		'id'           => (string) $bpsc_post_id,
		'image'        => array(
			'url' => $bpsc_thumb_url ? esc_url_raw( $bpsc_thumb_url ) : '',
			'alt' => $bpsc_thumb_alt ? wp_strip_all_tags( $bpsc_thumb_alt ) : '',
			'id'  => (int) $bpsc_thumb_id,
		),
		// Top-level imageAlt for PostCard compatibility.
		'imageAlt'     => $bpsc_thumb_alt ? wp_strip_all_tags( $bpsc_thumb_alt ) : '',
		'category'     => $bpsc_category_name,
		'title'        => html_entity_decode( wp_strip_all_tags( get_the_title() ), ENT_QUOTES, 'UTF-8' ),
		'excerpt'      => $bpsc_excerpt_raw,
		'author'       => $bpsc_author_name,
		'authorAvatar' => array(
			'url' => esc_url_raw( get_avatar_url( $bpsc_author_id, array( 'size' => 96 ) ) ),
			'alt' => $bpsc_author_name,
			'id'  => 0,
		),
		'date'         => get_the_date( 'M j, Y', $bpsc_post_id ),
		'readTime'     => $bpsc_read_time,
		'url'          => esc_url_raw( get_permalink( $bpsc_post_id ) ),
		'urlNewTab'    => $bpsc_open_in_new_tab,
	);
}
wp_reset_postdata();

// Inject resolved posts under _runtime so view.js can extract them.
$bpsc_attributes             = is_array( $attributes ) ? $attributes : array();
$bpsc_attributes['_runtime'] = array( 'posts' => $bpsc_resolved_posts );

// Sanitize the rich-text section title/subtitle server-side: block attributes are
// not run through kses on save, and the front end renders them as HTML.
$bpsc_bp_kses = array(
	'strong' => array(),
	'b'      => array(),
	'em'     => array(),
	'i'      => array(),
	'br'     => array(),
	'span'   => array( 'class' => true ),
	'a'      => array(
		'href'   => true,
		'target' => true,
		'rel'    => true,
	),
);
foreach ( array( 'title', 'subtitle' ) as $bpsc_bp_key ) {
	if ( isset( $bpsc_attributes['content'][ $bpsc_bp_key ] ) ) {
		$bpsc_attributes['content'][ $bpsc_bp_key ] = wp_kses(
			(string) $bpsc_attributes['content'][ $bpsc_bp_key ],
			$bpsc_bp_kses,
			array( 'http', 'https', 'mailto', 'tel' )
		);
	}
}

$bpsc_block_id = wp_unique_id( 'bpscBlogPostsSection-' );
?>
<div
	<?php echo wp_kses_data( get_block_wrapper_attributes() ); ?>
	id="<?php echo esc_attr( $bpsc_block_id ); ?>"
	data-attributes="<?php echo esc_attr( wp_json_encode( $bpsc_attributes ) ); ?>"
></div>
