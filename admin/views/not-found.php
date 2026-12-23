<?php
/**
 * View: 404 errors.
 *
 * @package EoSeo
 *
 * @var array<int, object>  $rows        Rows of the page.
 * @var string              $status      new, done or ignored.
 * @var int                 $total       Number of addresses of the list.
 * @var array<string, string> $bulk      Actions on the ticked rows.
 * @var int                 $pages       Number of pages.
 * @var int                 $paged       Current page.
 * @var array<int, string>  $suggestions Suggested destination per row ID.
 */

defined( 'ABSPATH' ) || exit;

$eo_seo_post = admin_url( 'admin-post.php' );
?>
<div class="wrap eo-seo-app">
	<?php EoSeo\Admin\Ui::header( 'eo-seo-404', __( '404 errors', 'eo-seo' ), __( 'Addresses requested by visitors or search engines that do not exist. Vulnerability probes and scripts are not logged, nor any IP address.', 'eo-seo' ) ); ?>

	<section class="eo-seo-card eo-seo-card--flush">
		<div class="eo-seo-card__bar">
			<nav class="eo-seo-segmented eo-seo-segmented--links" aria-label="<?php esc_attr_e( 'Filter', 'eo-seo' ); ?>">
				<a href="<?php echo esc_url( EoSeo\Admin\Admin::page_url( 'eo-seo-404' ) ); ?>" class="eo-seo-segmented__option<?php echo 'new' === $status ? ' is-current' : ''; ?>"><span><?php esc_html_e( 'To handle', 'eo-seo' ); ?></span></a>
				<a href="<?php echo esc_url( EoSeo\Admin\Admin::page_url( 'eo-seo-404', array( 'status' => 'done' ) ) ); ?>" class="eo-seo-segmented__option<?php echo 'done' === $status ? ' is-current' : ''; ?>"><span><?php esc_html_e( 'Handled', 'eo-seo' ); ?></span></a>
				<a href="<?php echo esc_url( EoSeo\Admin\Admin::page_url( 'eo-seo-404', array( 'status' => 'ignored' ) ) ); ?>" class="eo-seo-segmented__option<?php echo 'ignored' === $status ? ' is-current' : ''; ?>"><span><?php esc_html_e( 'Ignored', 'eo-seo' ); ?></span></a>
			</nav>
			<?php if ( $rows ) : ?>
				<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>" id="eo-seo-404-bulk" class="eo-seo-inline" data-eo-seo-bulk>
					<input type="hidden" name="action" value="eo_seo_404" />
					<?php wp_nonce_field( 'eo_seo_404' ); ?>
					<span class="eo-seo-muted" data-eo-seo-bulk-count role="status"></span>
					<label class="screen-reader-text" for="eo-seo-404-action"><?php esc_html_e( 'Action on the ticked addresses', 'eo-seo' ); ?></label>
					<select name="status" id="eo-seo-404-action" class="eo-seo-input" required>
						<option value=""><?php esc_html_e( 'Ticked addresses…', 'eo-seo' ); ?></option>
						<?php foreach ( $bulk as $eo_seo_value => $eo_seo_label ) : ?>
							<option value="<?php echo esc_attr( $eo_seo_value ); ?>"><?php echo esc_html( $eo_seo_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="eo-seo-button" data-eo-seo-bulk-submit><?php esc_html_e( 'Apply', 'eo-seo' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php if ( 'ignored' === $status ) : ?>
			<p class="eo-seo-help eo-seo-card__note"><?php esc_html_e( 'These addresses never come back to handle, even when they are requested again (scans, old files…).', 'eo-seo' ); ?></p>
		<?php endif; ?>

		<table class="eo-seo-table">
			<thead>
				<tr>
					<th scope="col" class="eo-seo-table__check"><input type="checkbox" data-eo-seo-bulk-all aria-label="<?php esc_attr_e( 'Select all the addresses of the page', 'eo-seo' ); ?>" /></th>
					<th scope="col"><?php esc_html_e( 'Address', 'eo-seo' ); ?></th>
					<th scope="col" class="eo-seo-table__num"><?php esc_html_e( 'Views', 'eo-seo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last view', 'eo-seo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Action', 'eo-seo' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="5" class="eo-seo-table__empty"><?php esc_html_e( 'Nothing here.', 'eo-seo' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $eo_seo_row ) : ?>
					<tr>
						<td class="eo-seo-table__check">
							<input type="checkbox" form="eo-seo-404-bulk" name="ids[]" value="<?php echo esc_attr( $eo_seo_row->id ); ?>" data-eo-seo-bulk-item aria-label="
							<?php
							/* translators: %s: address. */
							echo esc_attr( sprintf( __( 'Select %s', 'eo-seo' ), rawurldecode( $eo_seo_row->url ) ) );
							?>
							" />
						</td>
						<td>
							<code class="eo-seo-url"><?php echo esc_html( rawurldecode( $eo_seo_row->url ) ); ?></code>
							<?php if ( '' !== $eo_seo_row->referrer ) : ?>
								<span class="eo-seo-muted eo-seo-referrer">
									<?php
									/* translators: %s: referring page. */
									echo esc_html( sprintf( __( 'From %s', 'eo-seo' ), $eo_seo_row->referrer ) );
									?>
								</span>
							<?php endif; ?>
						</td>
						<td class="eo-seo-table__num"><?php echo esc_html( number_format_i18n( (int) $eo_seo_row->hits ) ); ?></td>
						<td class="eo-seo-muted"><?php echo esc_html( get_date_from_gmt( $eo_seo_row->last_seen, get_option( 'date_format' ) ) ); ?></td>
						<td class="eo-seo-actions">
							<?php if ( 'new' === $status ) : ?>
								<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>" class="eo-seo-inline">
									<input type="hidden" name="action" value="eo_seo_redirection_save" />
									<input type="hidden" name="origin" value="404" />
									<input type="hidden" name="type" value="301" />
									<input type="hidden" name="source" value="<?php echo esc_attr( $eo_seo_row->url ); ?>" />
									<?php wp_nonce_field( 'eo_seo_redirection_save' ); ?>
									<label class="screen-reader-text" for="eo-seo-target-<?php echo esc_attr( $eo_seo_row->id ); ?>"><?php esc_html_e( 'New address', 'eo-seo' ); ?></label>
									<input type="text" id="eo-seo-target-<?php echo esc_attr( $eo_seo_row->id ); ?>" name="target" class="eo-seo-input eo-seo-input--code eo-seo-input--small" required value="<?php echo esc_attr( $suggestions[ $eo_seo_row->id ] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'New address', 'eo-seo' ); ?>" />
									<button type="submit" class="eo-seo-button eo-seo-button--small eo-seo-button--primary"><?php esc_html_e( 'Redirect', 'eo-seo' ); ?></button>
								</form>
							<?php endif; ?>
							<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>" class="eo-seo-inline">
								<input type="hidden" name="action" value="eo_seo_404" />
								<input type="hidden" name="ids[]" value="<?php echo esc_attr( $eo_seo_row->id ); ?>" />
								<?php wp_nonce_field( 'eo_seo_404' ); ?>
								<?php if ( 'new' === $status ) : ?>
									<button type="submit" name="status" value="done" class="eo-seo-button eo-seo-button--link"><?php esc_html_e( 'Mark as handled', 'eo-seo' ); ?></button>
									<button type="submit" name="status" value="ignored" class="eo-seo-button eo-seo-button--link"><?php esc_html_e( 'Always ignore', 'eo-seo' ); ?></button>
								<?php else : ?>
									<button type="submit" name="status" value="new" class="eo-seo-button eo-seo-button--link"><?php esc_html_e( 'Back to handle', 'eo-seo' ); ?></button>
								<?php endif; ?>
								<button type="submit" name="status" value="delete" class="eo-seo-button eo-seo-button--link eo-seo-button--danger"><?php esc_html_e( 'Delete', 'eo-seo' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $rows ) : ?>
			<div class="eo-seo-card__foot">
				<details class="eo-seo-confirm">
					<summary class="eo-seo-button eo-seo-button--link">
						<?php
						/* translators: %s: number of addresses. */
						echo esc_html( sprintf( _n( 'Act on the %s address of this list…', 'Act on the %s addresses of this list…', $total, 'eo-seo' ), number_format_i18n( $total ) ) );
						?>
					</summary>
					<div class="eo-seo-confirm__panel">
						<p>
							<?php
							/* translators: %s: number of addresses. */
							echo esc_html( sprintf( _n( 'The action applies to the %s address of the list, on every page.', 'The action applies to the %s addresses of the list, on every page.', $total, 'eo-seo' ), number_format_i18n( $total ) ) );
							?>
							<?php esc_html_e( 'A deletion cannot be undone.', 'eo-seo' ); ?>
						</p>
						<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>" class="eo-seo-inline">
							<input type="hidden" name="action" value="eo_seo_404" />
							<input type="hidden" name="all" value="1" />
							<input type="hidden" name="from" value="<?php echo esc_attr( $status ); ?>" />
							<?php wp_nonce_field( 'eo_seo_404' ); ?>
							<?php foreach ( array_diff_key( $bulk, array( 'redirect' => true ) ) as $eo_seo_value => $eo_seo_label ) : ?>
								<button type="submit" name="status" value="<?php echo esc_attr( $eo_seo_value ); ?>" class="eo-seo-button eo-seo-button--small<?php echo 'delete' === $eo_seo_value ? ' eo-seo-button--danger' : ''; ?>"><?php echo esc_html( $eo_seo_label ); ?></button>
							<?php endforeach; ?>
						</form>
					</div>
				</details>
			</div>
		<?php endif; ?>

		<?php if ( $pages > 1 ) : ?>
			<div class="eo-seo-card__foot">
				<div class="eo-seo-pagination">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	</section>
</div>
