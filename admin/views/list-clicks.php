<?php
/**
 * View: "Clicks" cell of a content list, with its tooltip.
 *
 * @package EoSeo
 *
 * @var int                  $post_id Content.
 * @var array<string, mixed> $totals  Clicks, impressions, position, previous (clicks of the 28 days before).
 * @var string               $delta   Change against the 28 days before (empty: nothing to compare).
 * @var string               $trend   up, down or empty.
 * @var string               $title   Period of the figures.
 * @var array<string, string> $lines  Figures of the tooltip, by label.
 * @var string               $link    Google tab of the editor (empty: none).
 */

defined( 'ABSPATH' ) || exit;

$eo_seo_value  = number_format_i18n( $totals['clicks'] );
$eo_seo_tip_id = 'eo-seo-clicks-tip-' . $post_id;
?>
<span class="eo-seo-tip eo-seo-clicks">
	<?php if ( '' !== $link ) : ?>
		<a class="eo-seo-clicks__value" href="<?php echo esc_url( $link ); ?>" aria-describedby="<?php echo esc_attr( $eo_seo_tip_id ); ?>"><?php echo esc_html( $eo_seo_value ); ?></a>
	<?php else : ?>
		<span class="eo-seo-clicks__value" tabindex="0" aria-describedby="<?php echo esc_attr( $eo_seo_tip_id ); ?>"><?php echo esc_html( $eo_seo_value ); ?></span>
	<?php endif; ?>
	<?php if ( '' !== $delta ) : ?>
		<span class="eo-seo-clicks__delta<?php echo $trend ? ' eo-seo-clicks__delta--' . esc_attr( $trend ) : ''; ?>"><?php echo esc_html( $delta ); ?><span class="screen-reader-text"> <?php esc_html_e( 'Compared with the 28 days before', 'eo-seo' ); ?></span></span>
	<?php endif; ?>
	<span class="eo-seo-tip__content" role="tooltip" id="<?php echo esc_attr( $eo_seo_tip_id ); ?>">
		<span class="eo-seo-tip__title"><?php echo esc_html( $title ); ?></span>
		<?php if ( ! $totals['impressions'] ) : ?>
			<span><?php esc_html_e( 'Google showed this page on no search.', 'eo-seo' ); ?></span>
		<?php endif; ?>
		<?php foreach ( $lines as $eo_seo_label => $eo_seo_figure ) : ?>
			<span class="eo-seo-tip__figure"><span><?php echo esc_html( $eo_seo_label ); ?></span> <strong><?php echo esc_html( $eo_seo_figure ); ?></strong></span>
		<?php endforeach; ?>
		<?php if ( '' !== $link && $totals['impressions'] ) : ?>
			<span class="eo-seo-tip__hint"><?php esc_html_e( 'Click the figure to see the searches of the page.', 'eo-seo' ); ?></span>
		<?php endif; ?>
	</span>
</span>
