(function ($) {
	'use strict';

	var LOC_NOTE = 'Not case-sensitive. Separate multiple values with a comma.';

	// Prevents double-init when handlers rebuild parts of a row.
	function apply_selectwoo($elements, config) {
		$elements.each(function () {
			var $el = $(this);
			if (!$el.hasClass('select2-hidden-accessible')) {
				$el.select2(config);
				// Select2 mirrors the selected text into a title attribute, which shows
				// a redundant native tooltip on hover. Strip it on render and on change.
				var clearTitle = function () {
					$el.next('.select2-container').find('.select2-selection__rendered').removeAttr('title');
				};
				clearTitle();
				$el.on('change.esrawNoTitle', clearTitle);
			}
		});
	}

	function init_selects() {
		apply_selectwoo($('#esr-woo-table select:not([multiple])'), { minimumResultsForSearch: 10, width: '100%' });
		apply_selectwoo($('#esr-woo-table select[multiple]').not('.esraw-product-select'), { minimumResultsForSearch: 2, width: '100%' });
	}

	// Uses WC's built-in AJAX endpoint so we don't need a custom handler or a full product list upfront.
	function init_product_selects() {
		apply_selectwoo($('.esraw-product-select'), {
			ajax: {
				url: esr_vars.ajax_url,
				dataType: 'json',
				delay: 250,
				data: function (params) {
					return {
						term: params.term || '',
						action: 'woocommerce_json_search_products_and_variations',
						security: esr_vars.search_products_nonce
					};
				},
				processResults: function (data) {
					return {
						results: $.map(data, function (text, id) {
							return { id: id, text: text };
						})
					};
				},
				cache: true
			},
			language: {
				noResults: function () { return 'No products found'; }
			},
			minimumInputLength: 2,
			placeholder: esr_vars.search_products_placeholder || 'Search products…',
			width: 'resolve'
		});
	}

	// Shows warnings without blocking save — WC's modal AJAX submit can't be reliably prevented.
	function validateRulesTable() {
		var $table = $('#esr-woo-table');
		if (!$table.length) { return; }

		$('#esraw-validation-banner').remove();
		$table.find('tr').removeClass('esraw-row-error');
		$table.find('input[name*="[cost]"]').removeClass('esraw-field-error');

		var errors = [];
		var validTokens = ['[qty]', '[items]', '[weight]', '[subtotal]', '[subtotal_ex]', '[volume]'];
		var $rows = $table.find('tbody tr:not(.esr-empty-state)');

		$rows.each(function (i) {
			var $row = $(this);
			var rowNum = i + 1;
			var $cond = $row.find('select[name*="[condition]"]');
			var $cost = $row.find('input[name*="[cost]"]');

			if (!$cond.val()) {
				$row.addClass('esraw-row-error');
				errors.push('Row ' + rowNum + ': no condition selected.');
			}

			if ($cost.length && $cost.val().trim() === '') {
				$cost.addClass('esraw-field-error');
				errors.push('Row ' + rowNum + ': cost field is empty.');
			} else if ($cost.length) {
				var tokenMatches = $cost.val().match(/\[[^\]]+\]/g);
				if (tokenMatches) {
					tokenMatches.forEach(function (token) {
						if (validTokens.indexOf(token.toLowerCase()) === -1) {
							$cost.addClass('esraw-field-error');
							errors.push('Row ' + rowNum + ': unrecognised token "' + token + '".');
						}
					});
				}
			}
		});

		var freeRequires = $('select[name="woocommerce_esraw_method_free_requires"]').val();
		if ($rows.length === 0 && (!freeRequires || freeRequires === '')) {
			errors.push('No rules configured and no free shipping trigger set — customers may see this method with a cost of $0.00.');
		}

		if (errors.length) {
			var html = '<div id="esraw-validation-banner" class="notice notice-warning esraw-my-3">' +
				'<p><strong>Please review before saving:</strong></p><ul class="esraw-list-disc esraw-pl-5">';
			errors.forEach(function (msg) { html += '<li>' + msg + '</li>'; });
			html += '</ul></div>';
			$table.before(html);
		}
	}

	$(function () {
		$('#esraw_shipping_export_field').select2({ minimumResultsForSearch: 2 });
		$('#esraw_shipping_zones_import').select2({ minimumResultsForSearch: 2 });

		// Use the row's data-key, not the loop index: saved keys can have gaps.
		$("select[id*='easy_rate_condition_']").each(function () {
			$(this).on('change', function () {
				let key = $(this).closest('tr').data('key');
				let condition_val = $(this).val();
				let add_for_calcul = create_operators(key, condition_val);
				$('#easy_rate_operator_content_' + key).html(add_for_calcul);
				init_selects();
				init_product_selects();
			});
		});

		$(".esr_remove_all_tr").on('change', function () {
			if (this.checked) {
				$(".esr_remove_tr").each(function () {
					$(this).prop('checked', true);
				});
			} else {
				$(".esr_remove_tr").each(function () {
					$(this).prop('checked', false);
				});
			}
		});

		$("#esr-remove-rows").on('click', function (e) {
			e.preventDefault();
			var count = $(".esr_remove_tr:checked").length;
			if (count === 0) { return; }
			if (!confirm('Delete ' + count + ' selected rule(s)? This cannot be undone.')) { return; }
			$(".esr_remove_tr").each(function () {
				if (this.checked) {
					$(this).closest('tr').remove();
					$(".esr_remove_all_tr").prop('checked', false);
				}
			});
		});

		// Delegated so it also covers rows added after page load.
		// Inline delete is free for a few uses, then asks for a donation.
		$("#esr-woo-table").on('click', '.esr-remove-row', function (e) {
			e.preventDefault();
			var gate = esr_vars.inline_delete || { remaining: 0 };
			if (gate.remaining <= 0) {
				showDonationNotice();
				return;
			}
			if (!confirm('Delete this rule? This cannot be undone.')) { return; }
			$(this).closest('tr').remove();
			// Predict the remaining count; the server confirms it on save.
			gate.remaining = Math.max(0, gate.remaining - 1);
		});

		function showDonationNotice() {
			if ($('#esraw-donate-notice').length) { return; }
			var gate = esr_vars.inline_delete || {};
			var html = '<div id="esraw-donate-notice" class="notice notice-info esraw-my-3">' +
				'<p>' + (gate.message || 'Please donate to keep using this feature.') + '</p>' +
				'<p><a href="' + (gate.donate_url || '#') + '" target="_blank" rel="noopener noreferrer" class="button button-primary">' + (gate.donate || 'Donate') + '</a></p>' +
				'</div>';
			$('#esr-woo-table').before(html);
		}

		$("#esr-insert-new-row").on('click', function (e) {
			e.preventDefault();

			$("#esr-woo-table tbody .esr-empty-state").remove();

			let tr_last = $("#esr-woo-table tbody tr:last");
			let last_tr_key = tr_last.data('key');
			if (isNaN(last_tr_key)) {
				last_tr_key = 0;
			} else {
				last_tr_key = last_tr_key + 1;
			}

			let form_add = create_content(last_tr_key);
			$("#esr-woo-table tbody").append(form_add);
			init_selects();
			$('#easy_rate_condition_' + last_tr_key).on('change', function () {
				let condition_val = $(this).val();
				let add_for_calcul = create_operators(last_tr_key, condition_val);
				$('#easy_rate_operator_content_' + last_tr_key).html(add_for_calcul);
				init_selects();
				init_product_selects();
			});
		});

		// WC's modal submit fires a button click, not a form submit event.
		$(document).on('click', '.wc-backbone-modal-action:not(.button-secondary)', function () {
			if ($('#esr-woo-table').length) { validateRulesTable(); }
		});
		$('#esr-woo-table').closest('form').on('submit', function () {
			if ($('#esr-woo-table').length) { validateRulesTable(); }
		});

		init_selects();
		init_product_selects();

		function create_content(p) {
			let cond_choices = esr_vars.esraw_condition_choices;
			let cond_actions = esr_vars.esraw_condition_actions;

			let cond_choices_options = generate_select_option_for_group(cond_choices);
			let cond_actions_options = generate_select_option(cond_actions);

			var deleteCell = (esr_vars.inline_delete && esr_vars.inline_delete.enabled)
				? '<td><button type="button" class="esr-remove-row" aria-label="Delete this rule"><span class="dashicons dashicons-trash"></span></button></td>'
				: '';
			let content = '<tr data-key="' + p + '"><td><input type="checkbox" class="esr_remove_tr"></td>' +
				'<td><div class="easy_rate_condition_content" id="easy_rate_condition_content_' + p + '"><select id="easy_rate_condition_' + p +
				'" name="easy_rate[' + p + '][condition]" required>' + cond_choices_options + '</select>' +
				'<span class="easy_rate_operator_content" id="easy_rate_operator_content_' + p + '"></span></div></td>' +
				'<td><input type="text" placeholder="12.50 or 5+[qty]*1.50" name="easy_rate[' + p + '][cost]" required/></td>' +
				'<td><select id="easy_rate_action_' + p + '" name="easy_rate[' + p + '][action]">' + cond_actions_options + '</select></td>' +
				deleteCell + '</tr>';
			return content;
		}

		function generate_select_option_for_group(select_choices) {
			let select_options = '<option></option>';

			for (const key in select_choices) {
				if (Object.hasOwnProperty.call(select_choices, key)) {
					const choices = select_choices[key];
					select_options += '<optgroup label="' + key + '">';
					for (const choices_key in choices) {
						if (Object.hasOwnProperty.call(choices, choices_key)) {
							const choice = choices[choices_key];
							select_options += '<option value="' + choice + '">' + choices_key + '</option>';
						}
					}
					select_options += '</optgroup>';
				}
			}
			return select_options;
		}

		function generate_select_option(select_choices) {
			let select_options = '';
			for (const key in select_choices) {
				if (Object.hasOwnProperty.call(select_choices, key)) {
					const choices = select_choices[key];
					select_options += '<option value="' + key + '">' + choices + '</option>';
				}
			}
			return select_options;
		}

		function create_operators(p, val) {
			let content = '';
			let unit = '';

			if (val == 'subtotal' || 'subtotal_ex' == val) {
				unit = esr_vars.esraw_currency_symbol;
			} else if ('quantity' == val || 'cart_line_item' == val) {
				unit = 'qty';
			} else if ('weight' == val || 'dim_weight' == val) {
				unit = 'kg';
			} else if ('volume' == val) {
				unit = 'cm<sup>3</sup>';
			} else if ('max_dim' == val || 'total_dim' == val) {
				unit = 'cm';
			}

			let operators = esr_vars.esraw_operator;
			let select_options = '';

			for (const key in operators) {
				if (Object.hasOwnProperty.call(operators, key)) {
					const choices = operators[key];
					select_options += '<option value="' + key + '">' + choices + '</option>';
				}
			}

			if ('subtotal' == val || 'weight' == val || 'dim_weight' == val || 'volume' == val || 'max_dim' == val || 'total_dim' == val || 'subtotal_ex' == val || 'quantity' == val || 'cart_line_item' == val) {
				content = '<select id="easy_rate_operator_' + p + '" name="easy_rate[' + p + '][operator]" required>' + select_options + '</select>' +
					'<span class="esraw-text-[11px] esraw-mr-[3px]">From</span>' +
					'<input type="number" step="0.01" placeholder="min" name="easy_rate[' + p + '][operand1]"/>' +
					'<span class="esraw-text-[11px] esraw-my-0 esraw-mx-[3px]">To</span>' +
					'<input type="number" step="0.01" placeholder="no limit" name="easy_rate[' + p + '][operand2]"/>' +
					'<div class="easy_rate_unit">' + unit + '</div>';
			} else if ('contains_shipping_class' == val) {
				let ship_classes = esr_vars.esraw_ship_classes_array;
				let ship_options = '';

				for (const key_ship in ship_classes) {
					if (Object.hasOwnProperty.call(ship_classes, key_ship)) {
						const choices = ship_classes[key_ship];
						ship_options += '<option value="' + key_ship + '">' + choices + '</option>';
					}
				}

				content = '<select id="easy_rate_operator_' + p + '" name="easy_rate[' + p + '][operator]" required>' + select_options + '</select>' +
					'<select multiple id="esraw_ship_class" name="easy_rate[' + p + '][choices][]" required>' + ship_options + '</select>';
			} else if ('contains_product' == val) {
				// Options are loaded on demand via AJAX — no static list.
				content = '<select id="easy_rate_operator_' + p + '" name="easy_rate[' + p + '][operator]" required>' + select_options + '</select>' +
					'<select multiple class="esraw-product-select" name="easy_rate[' + p + '][choices][]" required></select>';
			} else if ('user_roles' == val) {
				let user_roles = esr_vars.esraw_user_roles;
				let options = '';

				for (const key_ship in user_roles) {
					if (Object.hasOwnProperty.call(user_roles, key_ship)) {
						const choices = user_roles[key_ship];
						options += '<option value="' + key_ship + '">' + choices + '</option>';
					}
				}

				content = '<select id="easy_rate_operator_' + p + '" name="easy_rate[' + p + '][operator]" required>' + select_options + '</select>' +
					'<select multiple id="esraw_user_roles" name="easy_rate[' + p + '][choices][]" required>' + options + '</select>';
			} else if ('zipcode' == val) {
				content = '<select id="easy_rate_operator_' + p + '" name="easy_rate[' + p + '][operator]" required>' + select_options + '</select>' +
					'<input type="text" placeholder="postcode1,postcode2,etc." name="easy_rate[' + p + '][choices]"/>' +
					'<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5">' + LOC_NOTE + '</span>';
			} else if ('city' == val) {
				content = '<select id="easy_rate_operator_' + p + '" name="easy_rate[' + p + '][operator]" required>' + select_options + '</select>' +
					'<input type="text" placeholder="city1,city2,etc." name="easy_rate[' + p + '][choices]"/>' +
					'<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5">' + LOC_NOTE + '</span>';
			} else if ('state' == val) {
				content = '<select id="easy_rate_operator_' + p + '" name="easy_rate[' + p + '][operator]" required>' + select_options + '</select>' +
					'<input type="text" placeholder="state1,state2,etc." name="easy_rate[' + p + '][choices]"/>' +
					'<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5">' + LOC_NOTE + '</span>';
			} else if ('country' == val) {
				content = '<select id="easy_rate_operator_' + p + '" name="easy_rate[' + p + '][operator]" required>' + select_options + '</select>' +
					'<input type="text" placeholder="country1,country2,etc." name="easy_rate[' + p + '][choices]"/>' +
					'<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5">' + LOC_NOTE + '</span>';
			}

			return content;
		}
	});

})(jQuery);
