/*
 * Product Filter by WBW - storefront engine 4: option rows, tabs and rating pills.
 * Native inputs carry the role and state; this adds the checked class on every option, and arrow key movement and
 * Enter to toggle on the inputs that keys names (tabs, rating pills; 4.1.4: other scripts add their looks to it).
 */
(function () {
	'use strict';
	// A plain object only: same-id elements in post content can make window.WPF4 a DOM collection.
	var W = window.WPF4;
	if (!W || W.constructor !== Object) { W = {}; }
	window.WPF4 = W;

	function Swatches(filter) {
		this.filter = filter;
		this.root = filter.root;
		this.bind();
		this.sync();
	}

	/** 4.1.4: the inputs that move with the arrow keys and toggle with Enter (a selector; scripts loaded later extend it). */
	Swatches.prototype.keys = '.wpf4__chipOpt input, .wpf4__star input';

	/**
	 * Mirror the native checked state on the label (for browsers without :has()).
	 */
	Swatches.prototype.sync = function () {
		var inputs = this.root.querySelectorAll('.wpf4__opt input');
		for (var i = 0; i < inputs.length; i++) {
			var label = inputs[i].closest('.wpf4__opt');
			if (label) { label.classList.toggle('is-checked', inputs[i].checked); }
		}
	};

	Swatches.prototype.bind = function () {
		var self = this;
		this.root.addEventListener('change', function (e) {
			if (e.target && e.target.matches && e.target.matches('.wpf4__opt input')) {
				var list = e.target.closest('.wpf4__list');
				if (list) {
					var all = list.querySelectorAll('input');
					for (var i = 0; i < all.length; i++) {
						var l = all[i].closest('.wpf4__opt');
						if (l) { l.classList.toggle('is-checked', all[i].checked); }
					}
				}
			}
		});
		this.root.addEventListener('keydown', function (e) {
			var input = e.target;
			if (!input || !input.matches || !self.keys || !input.matches(self.keys)) { return; }
			var list = input.closest('.wpf4__list, .wpf4__stars');
			if (!list) { return; }
			var inputs = Array.prototype.filter.call(list.querySelectorAll('input:not(:disabled)'), function (i) { var l = i.closest('.wpf4__opt'); return !l || (!l.hidden && !l.classList.contains('wpf4__opt--folded')); });
			var idx = inputs.indexOf(input);
			var next = null;
			switch (e.key) {
				case 'ArrowRight':
				case 'ArrowDown':
					next = inputs[(idx + 1) % inputs.length];
					break;
				case 'ArrowLeft':
				case 'ArrowUp':
					next = inputs[(idx - 1 + inputs.length) % inputs.length];
					break;
				case 'Home':
					next = inputs[0];
					break;
				case 'End':
					next = inputs[inputs.length - 1];
					break;
				case 'Enter':
					e.preventDefault();
					if (input.type === 'checkbox') {
						input.checked = !input.checked;
					} else {
						input.checked = true;
					}
					input.dispatchEvent(new Event('change', { bubbles: true }));
					return;
				default:
					return;
			}
			if (next) {
				e.preventDefault();
				next.focus();
				if (next.closest('.wpf4__stars') && next.closest('.wpf4__opt').scrollIntoView) { next.closest('.wpf4__opt').scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
				// Radios: moving focus with arrows also picks, like native radio groups.
				if (next.type === 'radio' && !next.checked) {
					next.checked = true;
					next.dispatchEvent(new Event('change', { bubbles: true }));
				}
			}
		});
	};

	W.Swatches = Swatches;
})();
