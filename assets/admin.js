/**
 * TermPilot screen: drag and drop, ↑↓, position field, "Sort A–Z", "Undo changes".
 *
 * The script only moves rows and renumbers them. "Save order" submits the form: before that
 * the script writes the order into one field, termpilot_order ("12,7,33"), and disables the
 * position fields (a long level would otherwise hit PHP max_input_vars). Without JS the
 * position fields are saved.
 */
(function () {
	'use strict';

	var dirty = false;
	var i18n = (window.TermPilot && window.TermPilot.i18n) || {};

	function confirmLeave() {
		return !dirty || window.confirm(i18n.leave || 'Leave without saving?');
	}

	// Taxonomy and level pickers navigate at once; the Open button stays for no-JS use.
	var picker = document.querySelector('.js-termpilot-picker');
	if (picker) {
		var taxSelect = picker.querySelector('.js-termpilot-taxonomy');
		var parentSelect = picker.querySelector('.js-termpilot-parent');

		[taxSelect, parentSelect].forEach(function (select) {
			if (!select) {
				return;
			}
			var current = select.value;

			select.addEventListener('change', function () {
				if (!confirmLeave()) {
					select.value = current;
					return;
				}
				// Another taxonomy — start from the top level.
				if (select === taxSelect && parentSelect) {
					parentSelect.value = '0';
				}
				dirty = false;
				picker.submit();
			});
		});
	}

	// Importing again replaces the current order — confirm.
	document.querySelectorAll('.js-termpilot-import').forEach(function (form) {
		form.addEventListener('submit', function (event) {
			if (!window.confirm(i18n.import || 'Replace the order?')) {
				event.preventDefault();
			}
		});
	});

	window.addEventListener('beforeunload', function (event) {
		if (dirty) {
			event.preventDefault();
			event.returnValue = '';
		}
	});

	var box = document.getElementById('termpilot');
	var list = box ? box.querySelector('.js-termpilot-list') : null;
	if (!list) {
		return;
	}

	// Level links inside the editor — confirm if there are unsaved changes.
	box.querySelectorAll('.js-termpilot-level, .termpilot-crumbs a').forEach(function (link) {
		link.addEventListener('click', function (event) {
			if (!confirmLeave()) {
				event.preventDefault();
			} else {
				dirty = false;
			}
		});
	});

	var form = box.querySelector('.js-termpilot-form');
	var orderField = box.querySelector('.js-termpilot-order');
	if (form && orderField) {
		form.addEventListener('submit', function () {
			orderField.value = rows().map(function (row) {
				return row.getAttribute('data-id');
			}).join(',');
			orderField.disabled = false;
			box.querySelectorAll('.js-termpilot-pos').forEach(function (input) {
				input.disabled = true;
			});
			dirty = false;
		});
	}

	function rows() {
		return Array.prototype.slice.call(list.children);
	}

	function field(row, selector) {
		return row.querySelector(selector);
	}

	/** Position numbers and arrow availability. */
	function refresh() {
		var all = rows();

		all.forEach(function (row, i) {
			field(row, '.js-termpilot-pos').value = i + 1;
			field(row, '.js-termpilot-up').disabled = i === 0;
			field(row, '.js-termpilot-down').disabled = i === all.length - 1;
		});
	}

	/** Moves a row to position pos (1-based). */
	function moveTo(row, pos) {
		var others = rows().filter(function (r) {
			return r !== row;
		});

		pos = Math.max(1, Math.min(pos, others.length + 1));
		list.insertBefore(row, others[pos - 1] || null);
	}

	function applyPosition(input, keepFocus) {
		var row = input.closest('.termpilot-row');
		var value = parseInt(input.value, 10);

		if (value > 0) {
			moveTo(row, value);
			dirty = true;
		}

		refresh();

		if (keepFocus) {
			input.focus();
		}
	}

	function sortRows(compare) {
		rows().sort(compare).forEach(function (row) {
			list.appendChild(row);
		});
		refresh();
	}

	box.addEventListener('click', function (event) {
		var button = event.target.closest('button');
		if (!button || !box.contains(button) || button.type === 'submit') {
			return;
		}

		var row = button.closest('.termpilot-row');
		var cls = button.classList;

		if (cls.contains('js-termpilot-up') && row.previousElementSibling) {
			list.insertBefore(row, row.previousElementSibling);
			dirty = true;
			refresh();
			(button.disabled ? field(row, '.js-termpilot-down') : button).focus();
		} else if (cls.contains('js-termpilot-down') && row.nextElementSibling) {
			list.insertBefore(row.nextElementSibling, row);
			dirty = true;
			refresh();
			(button.disabled ? field(row, '.js-termpilot-up') : button).focus();
		} else if (cls.contains('js-termpilot-alpha')) {
			var collator = window.Intl ? new Intl.Collator('ru', { numeric: true, sensitivity: 'base' }) : null;
			sortRows(function (a, b) {
				var x = a.getAttribute('data-title');
				var y = b.getAttribute('data-title');
				return collator ? collator.compare(x, y) : (x < y ? -1 : (x > y ? 1 : 0));
			});
			dirty = true;
		} else if (cls.contains('js-termpilot-reset')) {
			sortRows(function (a, b) {
				return Number(a.getAttribute('data-seq')) - Number(b.getAttribute('data-seq'));
			});
			dirty = false;
		}
	});

	box.addEventListener('change', function (event) {
		if (event.target.classList.contains('js-termpilot-pos')) {
			applyPosition(event.target);
		}
	});

	// Enter in a position field moves the row instead of submitting the form.
	box.addEventListener('keydown', function (event) {
		if (event.key === 'Enter' && event.target.classList.contains('js-termpilot-pos')) {
			event.preventDefault();
			applyPosition(event.target, true);
		}
	});

	/*
	 * Drag and drop (HTML5). Rows are dragged only by the ⋮⋮ handle: a row becomes draggable
	 * on mousedown on the handle, so text selection and inputs keep working.
	 */
	var dragged = null;

	function clearMarks() {
		rows().forEach(function (row) {
			row.classList.remove('is-drop-before', 'is-drop-after');
		});
	}

	list.addEventListener('mousedown', function (event) {
		var handle = event.target.closest('.js-termpilot-handle');
		if (handle) {
			handle.closest('.termpilot-row').draggable = true;
		}
	});

	list.addEventListener('mouseup', function () {
		rows().forEach(function (row) {
			row.draggable = false;
		});
	});

	list.addEventListener('dragstart', function (event) {
		dragged = event.target.closest('.termpilot-row');
		if (!dragged) {
			return;
		}
		dragged.classList.add('is-dragging');
		event.dataTransfer.effectAllowed = 'move';
		event.dataTransfer.setData('text/plain', dragged.getAttribute('data-id'));
	});

	list.addEventListener('dragover', function (event) {
		var row = event.target.closest('.termpilot-row');
		if (!dragged || !row || row === dragged) {
			return;
		}
		event.preventDefault();
		event.dataTransfer.dropEffect = 'move';

		var rect = row.getBoundingClientRect();
		var after = event.clientY > rect.top + rect.height / 2;

		clearMarks();
		row.classList.add(after ? 'is-drop-after' : 'is-drop-before');
	});

	list.addEventListener('drop', function (event) {
		var row = event.target.closest('.termpilot-row');
		if (!dragged || !row || row === dragged) {
			return;
		}
		event.preventDefault();

		var after = row.classList.contains('is-drop-after');
		list.insertBefore(dragged, after ? row.nextElementSibling : row);
		dirty = true;
		refresh();
	});

	list.addEventListener('dragend', function () {
		if (dragged) {
			dragged.classList.remove('is-dragging');
			dragged.draggable = false;
		}
		dragged = null;
		clearMarks();
	});

	refresh();

	// Opened from the term list's Order link — scroll to the term.
	var highlighted = list.querySelector('.termpilot-row--highlight');
	if (highlighted) {
		highlighted.scrollIntoView({ block: 'center' });
	}
}());
