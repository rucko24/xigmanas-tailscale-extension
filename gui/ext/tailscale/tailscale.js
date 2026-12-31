// tabs without loading the page again, the back to top button and the maintenance buttons
$(function() {
	var texts = window.tailscaleTexts;

	// back to the first line of Information and Log, as in the Bastille extension
	var backToTop = $('<button type="button" id="back-to-top"><svg class="back-to-top-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg></button>')
		.attr({ title: 'Back to top', 'aria-label': 'Back to top' })
		.appendTo('body');
	var box = function() { return $('.ts-box:visible'); };
	var arrow = function() {
		backToTop.toggleClass('visible',box().length > 0 && box().scrollTop() > 300);
	};
	$('.ts-box').on('scroll',arrow);
	backToTop.on('click',function() {
		box()[0].scrollTo({ top: 0, behavior: 'smooth' });
	});
	// what surrounds the box is not the same in every browser: measure it, so that only the box scrolls
	var fit = function() {
		if(box().length === 0) {
			return;
		}
		var pre = box()[0], frame = document.getElementById('area_data_frame'), position = pre.scrollTop;
		frame.scrollTop = 0;
		// first too tall, then what is after it can be told from the empty space
		pre.style.setProperty('--ts-box-height',frame.clientHeight + 'px');
		var above = pre.getBoundingClientRect().top - frame.getBoundingClientRect().top;
		var after = frame.scrollHeight - above - pre.offsetHeight;
		pre.style.setProperty('--ts-box-height',Math.floor(frame.clientHeight - above - after) - 1 + 'px');
		pre.scrollTop = position;
	};
	if(window.ResizeObserver) {
		new ResizeObserver(fit).observe(document.getElementById('area_data_frame'));
	}

	var show = function(name) {
		if($('div[data-ts-tab="' + name + '"]').length === 0) {
			name = 'settings';
		}
		$('div[data-ts-tab]').each(function() {
			$(this).prop('hidden',$(this).attr('data-ts-tab') !== name);
		});
		$('#tabnav a').each(function() {
			var mine = $(this).attr('href') === '#' + name;
			$(this).parent().toggleClass('tabact',mine).toggleClass('tabinact',!mine);
		});
		fit();
		arrow();
	};
	$('#tabnav a').on('click',function(event) {
		event.preventDefault();
		// XigmaNAS shows its spinner on a click in a tab bar, it waits for a new page
		event.stopPropagation();
		history.replaceState(null,'',$(this).attr('href'));
		show($(this).attr('href').substring(1));
	});
	show(window.location.hash.substring(1));

	// Information and Log follow the service while one of them is shown
	setInterval(function() {
		if(box().length === 0 || document.hidden) {
			return;
		}
		fetch('tailscale_ext.php?refresh=1',{ credentials: 'same-origin' }).then(function(response) {
			return response.json();
		}).then(function(reply) {
			$.each({ information: reply.information, log: reply.log },function(name,text) {
				var element = $('#ts_' + name);
				if(text !== undefined && element.text() !== text) {
					element.text(text);
				}
			});
		}).catch(function() {});
	},5000);

	// Enter in the field saves the routes, it does not press the first button of the form
	$('#routes').on('keydown',function(event) {
		if(event.key === 'Enter') {
			event.preventDefault();
			$('#save_routes').trigger('click');
		}
	});

	var progress = $('#ts_progress');
	var say = function(text) {
		progress.text(text).prop('hidden',false);
	};
	var ask = function(action) {
		var data = new FormData(document.getElementById('iform'));
		data.set('maintenance',action);
		return fetch('tailscale_ext.php',{ method: 'POST',body: data,credentials: 'same-origin' }).then(function(response) {
			if(!response.ok) {
				throw new Error(response.status);
			}
			return response.json();
		});
	};
	var busy = function(on) {
		$('[data-ts-action]').prop('disabled',on);
	};
	var failed = function() {
		busy(false);
		say(texts.silent);
	};
	var installed = $('#ts_version').text();
	var version = function() {
		var cell = $('#ts_version').text(texts.checking).css({ color: '', fontWeight: '' });
		return ask('version').then(function(reply) {
			var old = reply.offered !== '-' && reply.offered !== reply.used;
			var text = reply.offered === '-' ? texts.unknown : (old ? texts.newer : texts.current);
			// red: there is a newer one
			cell.text(text.replace('%s',reply.used).replace('%s',reply.offered)).css({ color: old ? '#c00000' : '', fontWeight: old ? 'bold' : '' });
		}).catch(function() {
			cell.text(installed);
		});
	};
	var follow = function(misses) {
		setTimeout(function() {
			ask('status').then(function(status) {
				say(status.log || texts.starting);
				if(status.state === 'done') {
					setTimeout(function() { window.location.reload(); },4000);
				} else if(status.state === 'current' || status.state === 'error') {
					busy(false);
				} else if(misses < 180) {
					follow(misses + 1);
				} else {
					failed();
				}
			}).catch(function() {
				if(misses < 180) {
					follow(misses + 1);
				} else {
					failed();
				}
			});
		},1000);
	};
	$('[data-ts-action]').on('click',function(event) {
		event.preventDefault();
		var action = $(this).attr('data-ts-action');
		if(action === 'refresh') {
			busy(true);
			version().then(function() { busy(false); });
			return;
		}
		if(action === 'uninstall' && !window.confirm(texts.confirm)) {
			return;
		}
		busy(true);
		ask(action).then(function() {
			if(action === 'uninstall') {
				say(texts.removing);
				setTimeout(function() { window.location.href = 'index.php'; },10000);
			} else {
				say(texts.starting);
				follow(0);
			}
		}).catch(failed);
	});
	version();
});
