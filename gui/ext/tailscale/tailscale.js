// tabs without loading the page again, the back to top button and the maintenance buttons
// an address as a number, null when it is none
function tailscaleAddress(address) {
	if(/^((25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(25[0-5]|2[0-4]\d|1?\d?\d)$/.test(address)) {
		return { version: 4, value: address.split('.').reduce(function(sum,part) { return sum * 256n + BigInt(part); },0n) };
	}
	if(!/^[0-9a-f:.]*:[0-9a-f:.]*$/i.test(address)) {
		return null;
	}
	var full;
	try {
		// the browser knows the ways to write IPv6, it gives the short one back
		full = new URL('http://[' + address + ']/').hostname.slice(1,-1);
	} catch(error) {
		return null;
	}
	var halves = full.split('::').map(function(half) { return half === '' ? [] : half.split(':'); });
	var words = halves.length === 1 ? halves[0] : halves[0].concat(Array(8 - halves[0].length - halves[1].length).fill('0'),halves[1]);
	return { version: 6, value: words.reduce(function(sum,word) { return sum * 65536n + BigInt('0x' + word); },0n) };
}

// what the field "Subnet routes" holds, the same rules as tailscale_routes() on the server
function tailscaleRoutes(text) {
	var parts = text.split(/[\s,]+/).filter(Boolean), versions = [];
	for(var i = 0; i < parts.length; i++) {
		var pieces = parts[i].split('/');
		var address = pieces.length === 2 && /^\d+$/.test(pieces[1]) ? tailscaleAddress(pieces[0]) : null;
		var size = address && address.version === 4 ? 32 : 128, bits = address ? Number(pieces[1]) : 0;
		if(!address || bits < 1 || bits > size) {
			return { wrong: parts[i] };
		}
		var rest = address.value % (1n << BigInt(size - bits));
		if(rest !== 0n) {
			// the address of a machine, not of a network: tell which one was meant
			var network = address.value - rest, meant = '';
			if(address.version === 4) {
				meant = [24n,16n,8n,0n].map(function(shift) { return (network >> shift) % 256n; }).join('.') + '/' + bits;
			}
			return { wrong: parts[i], meant: meant };
		}
		versions.push(address.version);
	}
	return { count: parts.length, versions: versions };
}

$(function() {
	var texts = window.tailscaleTexts;

	// tells while typing whether the subnets are right, as Diagnostics > Ping does with its target
	var field = $('#routes');
	var hint = $('<span id="routes_hint" aria-live="polite" style="margin-left: 0.6em; font-weight: bold;"></span>').insertAfter('#save_routes');
	var check = function(done) {
		var found = tailscaleRoutes(field.val()), message = '', ok = false;
		if(found.wrong !== undefined) {
			// not while the last one is still being written
			if(done || /[\s,]/.test(field.val().slice(field.val().lastIndexOf(found.wrong) + found.wrong.length))) {
				message = found.meant ? texts.meant.replace('%s',found.wrong).replace('%s',found.meant) : texts.invalid.replace('%s',found.wrong);
			}
		} else if(found.count > 0) {
			message = found.count === 1 ? 'IPv' + found.versions[0] : texts.subnets.replace('%s',found.count);
			ok = true;
		}
		hint.empty().css('color',ok ? '#2e7d32' : '#c62828');
		if(message !== '') {
			hint.append($('<img alt="" style="vertical-align: middle; margin-right: 0.3em;">').attr('src',ok ? texts.iconOk : texts.iconError),document.createTextNode(message));
		}
	};
	// what is half written is not wrong yet: the mistake shows after a moment without typing
	var pause;
	field.on('input',function() {
		check(false);
		clearTimeout(pause);
		pause = setTimeout(function() { check(true); },700);
	}).on('change blur',function() { check(true); });
	check(true);

	// back to the first line of Information and Log, as in the Bastille extension
	var backToTop = $('<button type="button" id="back-to-top"><svg class="back-to-top-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg></button>')
		.attr({ title: 'Back to top', 'aria-label': 'Back to top' })
		.appendTo('body');
	var box = function() { return $('.ts-box:visible'); };
	var arrow = function() {
		// Settings overflows by little: there any scrolling shows it
		backToTop.toggleClass('visible',box().length > 0 && box().scrollTop() > (box().is('pre') ? 40 : 0));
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

	// Enter in a field saves it, it does not press the first button of the form
	$('input[data-button]').on('keydown',function(event) {
		if(event.key === 'Enter') {
			event.preventDefault();
			$('#' + $(this).attr('data-button')).trigger('click');
		}
	});

	// the chooser of XigmaNAS for folders and files, it writes what is chosen into window.ifield
	$('#browse_taildrop,#browse_send').on('click',function() {
		var field = document.getElementById(this.id === 'browse_send' ? 'send_file' : 'taildrop');
		window.ifield = field;
		var chooser = window.open('filechooser_popup.php?p=' + encodeURIComponent(field.value || '/mnt') + '&sd=/mnt','filechooser','scrollbars=yes,toolbar=no,menubar=no,statusbar=no,width=550,height=300');
		if(chooser) {
			chooser.ifield = field;
		}
	});

	// whether a device answers, and whether the way to it is direct
	// on the document: Refresh writes the list of devices again
	$(document).on('click','[data-ping]',function(event) {
		event.preventDefault();
		var button = $(this).prop('disabled',true), ip = button.attr('data-ping');
		button.next('span').css('color','').text('...');
		var row = function() { return $('[data-ping="' + ip + '"]'); };
		var data = new FormData(document.getElementById('iform'));
		data.set('ping',button.attr('data-ping'));
		fetch('tailscale_ext.php',{ method: 'POST',body: data,credentials: 'same-origin' }).then(function(response) {
			if(!response.ok) {
				throw new Error(response.status);
			}
			return response.json();
		}).then(function(reply) {
			row().next('span').css('color',reply.ok ? '#2e7d32' : '#c62828').text(reply.text);
		}).catch(function() {
			row().next('span').css('color','#c62828').text('no answer from the server, load the page again');
		}).then(function() {
			row().prop('disabled',false);
		});
	});

	// how things are now, without loading the page again: what is being typed stays
	var seen = {}, asking = false;
	$('[data-live]').each(function() {
		seen[$(this).attr('data-live')] = this.innerHTML;
	});
	// only what changed on the server is written again, the answers of the pings stay
	var write = function(page) {
		$('[data-live]').each(function() {
			var key = $(this).attr('data-live'), fresh = page.querySelector('[data-live="' + key + '"]');
			this.hidden = fresh.hidden;
			if(seen[key] === fresh.innerHTML) {
				return;
			}
			seen[key] = fresh.innerHTML;
			var answers = $(this).find('[data-ping]').map(function() {
				return { ip: $(this).attr('data-ping'),answer: $(this).next('span').clone(),busy: this.disabled };
			}).get();
			this.innerHTML = fresh.innerHTML;
			var cell = $(this);
			$.each(answers,function(index,old) {
				cell.find('[data-ping="' + old.ip + '"]').prop('disabled',old.busy).next('span').replaceWith(old.answer);
			});
		});
		$('#hostname,#taildrop,#browse_taildrop,#send_file,#browse_send,#save_name,#save_taildrop,#routes,#save_routes').each(function() {
			this.disabled = page.getElementById(this.id).disabled;
		});
	};
	var update = function() {
		if(asking) {
			return $.Deferred().resolve().promise();
		}
		asking = true;
		return fetch('tailscale_ext.php?live=1',{ credentials: 'same-origin',cache: 'no-store' }).then(function(response) {
			return response.text();
		}).then(function(text) {
			asking = false;
			var page = new DOMParser().parseFromString(text,'text/html');
			if(!page.querySelector('[data-live]')) {
				// another page came, the session ended for example
				window.location.reload();
				return;
			}
			write(page);
			$('#refreshed').css('color','').text(texts.updated.replace('%s',new Date().toLocaleTimeString()));
		}).catch(function() {
			asking = false;
			$('#refreshed').css('color','#c62828').text(texts.silent);
		});
	};
	setInterval(function() {
		if(!document.hidden && $('div[data-ts-tab="settings"]:visible').length > 0) {
			update();
		}
	},5000);
	// on the document: one of the buttons is in a cell which is written again
	$(document).on('click','.ts-refresh',function(event) {
		event.preventDefault();
		$('#refreshed').css('color','').text('...');
		update();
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
	// the version in use in a cell, red when there is a newer one
	var tell = function(action,selector,unknown,newer) {
		var cell = $(selector), before = cell.text();
		cell.text(texts.checking).css({ color: '', fontWeight: '' });
		return ask(action).then(function(reply) {
			var old = reply.offered !== '-' && reply.offered !== reply.used;
			var text = reply.offered === '-' ? unknown : (old ? newer : texts.current);
			cell.text(text.replace('%s',reply.used).replace('%s',reply.offered)).css({ color: old ? '#c00000' : '', fontWeight: old ? 'bold' : '' });
		}).catch(function() {
			cell.text(before);
		});
	};
	// the extension and the Tailscale program
	var version = function() {
		return Promise.all([
			tell('version','#ts_version',texts.unknown,texts.newer),
			tell('package_version','#ts_package_version',texts.noPackage,texts.newerPackage)
		]);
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
