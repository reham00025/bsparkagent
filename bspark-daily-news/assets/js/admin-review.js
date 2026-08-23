jQuery(document).ready(function($) {
	$('.dbs-inspect-btn').on('click', function(e) {
		e.preventDefault();
		var articleId = $(this).data('id');
		$('#dbs-inspect-article-id').val(articleId);

		$.post(dbsAdmin.ajax_url, {
			action: 'dbs_inspect_article',
			nonce: dbsAdmin.nonce,
			article_id: articleId
		}, function(res) {
			if (res.success) {
				var data = res.data;
				$('#dbs-modal-source-content').html(data.doc ? (data.doc.permitted_content || '<i>Metadata Only</i>') : '<i>No content</i>');

				if (data.enrichment) {
					var html = '<h4>' + $('<div>').text(data.enrichment.headline).html() + '</h4>';
					html += '<p><strong>Summary:</strong> ' + $('<div>').text(data.enrichment.summary).html() + '</p>';
					html += '<hr>' + data.enrichment.body_html;
					$('#dbs-modal-ai-draft').html(html);
				} else {
					$('#dbs-modal-ai-draft').html('<i>No AI enrichment</i>');
				}

				if (data.claims && data.claims.length > 0) {
					var claimsHtml = '<ul>';
					$.each(data.claims, function(i, claim) {
						claimsHtml += '<li><strong>Claim:</strong> ' + $('<div>').text(claim.claim_text).html() + '<br><em>Evidence:</em> ' + $('<div>').text(claim.evidence_excerpt).html() + '<br><span class="dbs-badge badge-' + claim.evidence_match_status + '">' + claim.evidence_match_status + '</span></li><hr>';
					});
					claimsHtml += '</ul>';
					$('#dbs-modal-claims').html(claimsHtml);
				} else {
					$('#dbs-modal-claims').html('<i>No extracted claims</i>');
				}

				$('#dbs-review-modal').show();
			} else {
				alert(res.data.message || 'Error fetching article details');
			}
		});
	});

	$('.dbs-modal-close').on('click', function() {
		$('#dbs-review-modal').hide();
	});

	$('#dbs-btn-approve').on('click', function() {
		var articleId = $('#dbs-inspect-article-id').val();
		$.post(dbsAdmin.ajax_url, {
			action: 'dbs_approve_article',
			nonce: dbsAdmin.nonce,
			article_id: articleId
		}, function(res) {
			if (res.success) {
				alert(res.data.message);
				window.location.reload();
			} else {
				alert(res.data.error || 'Approval failed');
			}
		});
	});

	$('#dbs-btn-reject').on('click', function() {
		var articleId = $('#dbs-inspect-article-id').val();
		var reason = prompt('Please enter rejection reason:', 'Unsuitable content');
		if (reason !== null) {
			$.post(dbsAdmin.ajax_url, {
				action: 'dbs_reject_article',
				nonce: dbsAdmin.nonce,
				article_id: articleId,
				reason: reason
			}, function(res) {
				if (res.success) {
					alert(res.data.message);
					window.location.reload();
				} else {
					alert(res.data.error || 'Rejection failed');
				}
			});
		}
	});

	$('#dbs-btn-takedown').on('click', function() {
		var articleId = $('#dbs-inspect-article-id').val();
		var reason = prompt('Please enter takedown reason:', 'Copyright or policy violation');
		if (reason !== null) {
			$.post(dbsAdmin.ajax_url, {
				action: 'dbs_takedown_article',
				nonce: dbsAdmin.nonce,
				article_id: articleId,
				reason: reason
			}, function(res) {
				if (res.success) {
					alert(res.data.message);
					window.location.reload();
				} else {
					alert(res.data.error || 'Takedown failed');
				}
			});
		}
	});
});
