<?php
/**
 * Contact Info Section - server-side render.
 *
 * Display-only: emits the hydration node for view.js. No form, nothing is
 * stored. Block attributes are not run through kses on save, so the map embed
 * URL is restricted to https here; links are also sanitised client-side.
 *
 * @package SectionCollection
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bpsc_ci_id    = wp_unique_id( 'bpscContactInfoSection-' );
$bpsc_ci_attrs = is_array( $attributes ) ? $attributes : [];

if ( isset( $bpsc_ci_attrs['content']['mapEmbedUrl'] ) ) {
	$bpsc_ci_attrs['content']['mapEmbedUrl'] = esc_url_raw( (string) $bpsc_ci_attrs['content']['mapEmbedUrl'], [ 'https' ] );
}
?>
<div <?php echo wp_kses_data( get_block_wrapper_attributes() ); ?> id='<?php echo esc_attr( $bpsc_ci_id ); ?>' data-attributes='<?php echo esc_attr( wp_json_encode( $bpsc_ci_attrs ) ); ?>'></div>
