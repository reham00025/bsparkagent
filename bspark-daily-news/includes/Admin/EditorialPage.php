<?php

namespace DBS\Admin;

use DBS\Editorial\ReviewQueueTable;
use DBS\Editorial\WorkflowManager;
use DBS\Editorial\TakedownManager;
use DBS\Publishing\PostPublisher;
use DBS\Core\Database;
use DBS\Core\Security;
use DBS\Core\CapabilityManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EditorialPage {

	public static function render() {
		Security::check_capability( CapabilityManager::CAP_MANAGE_NEWS );

		$table = new ReviewQueueTable();
		$table->prepare_items();
		?>
		<div class="wrap dbs-admin-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'DailyBspark News Editorial Queue', 'bspark-daily-news' ); ?></h1>
			<hr class="wp-header-end" />

			<ul class="subsubsub">
				<li><a href="?page=dbs-news&status=needs_review" class="<?php echo ( ($_GET['status'] ?? 'needs_review') === 'needs_review' ) ? 'current' : ''; ?>"><?php esc_html_e( 'Needs Review', 'bspark-daily-news' ); ?></a> |</li>
				<li><a href="?page=dbs-news&status=approved" class="<?php echo ( ($_GET['status'] ?? '') === 'approved' ) ? 'current' : ''; ?>"><?php esc_html_e( 'Approved', 'bspark-daily-news' ); ?></a> |</li>
				<li><a href="?page=dbs-news&status=rejected" class="<?php echo ( ($_GET['status'] ?? '') === 'rejected' ) ? 'current' : ''; ?>"><?php esc_html_e( 'Rejected', 'bspark-daily-news' ); ?></a> |</li>
				<li><a href="?page=dbs-news&status=taken_down" class="<?php echo ( ($_GET['status'] ?? '') === 'taken_down' ) ? 'current' : ''; ?>"><?php esc_html_e( 'Taken Down', 'bspark-daily-news' ); ?></a></li>
			</ul>

			<form method="post">
				<?php $table->display(); ?>
			</form>
		</div>

		<!-- Review Modal -->
		<div id="dbs-review-modal" class="dbs-modal" style="display:none;">
			<div class="dbs-modal-content">
				<span class="dbs-modal-close">&times;</span>
				<h2><?php esc_html_e( 'Editorial Claim Inspector & Side-by-Side Review', 'bspark-daily-news' ); ?></h2>
				<div class="dbs-modal-grid">
					<div class="dbs-col">
						<h3><?php esc_html_e( 'Permitted Source Excerpt', 'bspark-daily-news' ); ?></h3>
						<div id="dbs-modal-source-content" class="dbs-box"></div>
					</div>
					<div class="dbs-col">
						<h3><?php esc_html_e( 'Grounded AI Draft', 'bspark-daily-news' ); ?></h3>
						<div id="dbs-modal-ai-draft" class="dbs-box"></div>
					</div>
					<div class="dbs-col">
						<h3><?php esc_html_e( 'Verified Claims Evidence', 'bspark-daily-news' ); ?></h3>
						<div id="dbs-modal-claims" class="dbs-box"></div>
					</div>
				</div>
				<div class="dbs-modal-actions">
					<input type="hidden" id="dbs-inspect-article-id" value="0" />
					<button id="dbs-btn-approve" class="button button-primary button-large"><?php esc_html_e( 'Approve & Create WP Draft', 'bspark-daily-news' ); ?></button>
					<button id="dbs-btn-reject" class="button button-secondary button-large"><?php esc_html_e( 'Reject', 'bspark-daily-news' ); ?></button>
					<button id="dbs-btn-takedown" class="button button-link-delete button-large"><?php esc_html_e( 'Execute Takedown', 'bspark-daily-news' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}
}

// Register Secure AJAX Handlers
add_action( 'wp_ajax_dbs_inspect_article', function() {
	check_ajax_referer( 'dbs_admin_nonce', 'nonce' );
	Security::check_capability( CapabilityManager::CAP_MANAGE_NEWS );

	$article_id = (int) ( $_POST['article_id'] ?? 0 );

	$articles_table    = Database::get_table( 'articles' );
	$docs_table        = Database::get_table( 'source_documents' );
	$enrichments_table = Database::get_table( 'enrichments' );
	$claims_table      = Database::get_table( 'claims' );

	$article = Database::get_row( "SELECT * FROM {$articles_table} WHERE id = %d", array( $article_id ) );
	if ( ! $article ) {
		wp_send_json_error( array( 'message' => 'Article not found' ) );
	}

	$doc = Database::get_row( "SELECT * FROM {$docs_table} WHERE id = %d", array( $article->source_document_id ) );
	$enrichment = Database::get_row( "SELECT * FROM {$enrichments_table} WHERE article_id = %d ORDER BY id DESC LIMIT 1", array( $article_id ) );
	$claims = Database::get_results( "SELECT * FROM {$claims_table} WHERE article_id = %d", array( $article_id ) );

	wp_send_json_success( array(
		'article'    => $article,
		'doc'        => $doc,
		'enrichment' => $enrichment ? json_decode( $enrichment->structured_output_json, true ) : null,
		'claims'     => $claims,
	) );
} );

add_action( 'wp_ajax_dbs_approve_article', function() {
	check_ajax_referer( 'dbs_admin_nonce', 'nonce' );
	Security::check_capability( CapabilityManager::CAP_PUBLISH_NEWS );

	$article_id = (int) ( $_POST['article_id'] ?? 0 );
	$user_id    = get_current_user_id();

	$res = WorkflowManager::approve_article( $article_id, $user_id );
	if ( ! $res['success'] ) {
		wp_send_json_error( $res );
	}

	$pub_res = PostPublisher::create_draft_post( $article_id );
	if ( ! $pub_res['success'] ) {
		wp_send_json_error( $pub_res );
	}

	wp_send_json_success( array( 'message' => 'Article approved and WordPress draft created successfully!', 'wp_post_id' => $pub_res['wp_post_id'] ) );
} );

add_action( 'wp_ajax_dbs_reject_article', function() {
	check_ajax_referer( 'dbs_admin_nonce', 'nonce' );
	Security::check_capability( CapabilityManager::CAP_MANAGE_NEWS );

	$article_id = (int) ( $_POST['article_id'] ?? 0 );
	$reason     = sanitize_text_field( $_POST['reason'] ?? 'Rejected by editor' );
	$user_id    = get_current_user_id();

	$res = WorkflowManager::reject_article( $article_id, $reason, $user_id );
	if ( ! $res['success'] ) {
		wp_send_json_error( $res );
	}

	wp_send_json_success( array( 'message' => 'Article rejected successfully.' ) );
} );

add_action( 'wp_ajax_dbs_takedown_article', function() {
	check_ajax_referer( 'dbs_admin_nonce', 'nonce' );
	Security::check_capability( CapabilityManager::CAP_MANAGE_NEWS );

	$article_id = (int) ( $_POST['article_id'] ?? 0 );
	$reason     = sanitize_text_field( $_POST['reason'] ?? 'Editorial takedown' );
	$user_id    = get_current_user_id();

	$res = TakedownManager::execute_takedown( $article_id, $reason, $user_id, true );
	if ( ! $res['success'] ) {
		wp_send_json_error( $res );
	}

	wp_send_json_success( array( 'message' => 'Takedown executed successfully.' ) );
} );
