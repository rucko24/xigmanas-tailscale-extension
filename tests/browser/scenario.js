// what a person does with the page; each line of the result is one thing which was seen
$(window).on('load',async function() {
	var seen = {};
	var wait = function(milliseconds) { return new Promise(function(done) { setTimeout(done,milliseconds); }); };
	var text = function(selector) { return $(selector).text().replace(/\s+/g,' ').trim(); };
	var tab = function(name) { $('#tabnav a[href="#' + name + '"]')[0].click(); };
	var visible = function() { return $('div[data-ts-tab]:visible').attr('data-ts-tab'); };
	try {
		window.neverReloaded = true;
		await wait(500);
		seen.tab_at_start = visible();
		seen.hint_of_the_saved_route = text('#routes_hint');
		seen.version = text('#ts_version');
		seen.package_version = text('#ts_package_version');
		seen.enabled_link = $('[data-live="https"] a').attr('href') || '';

		$('#routes').val('192.168.1.57/24').trigger('input');
		seen.mistake_at_once = text('#routes_hint');
		await wait(900);
		seen.mistake_after_a_pause = text('#routes_hint');
		seen.same_rules_as_the_server = window.routeCases.map(function(value) { return tailscaleRoutes(value).wrong === undefined; });

		tab('information');
		seen.tab_clicked = visible();
		tab('settings');

		$('[data-ping]').first()[0].click();
		await wait(800);
		seen.ping = text($('[data-ping]').first().next('span'));

		var box = $('div[data-ts-tab="settings"] .ts-box');
		seen.arrow_at_the_top = $('#back-to-top').hasClass('visible');
		box.scrollTop(50).trigger('scroll');
		seen.arrow_after_scrolling = $('#back-to-top').hasClass('visible');
		seen.buttons_outside_the_scrolling = $('.ts-box [data-live="actions"]').length === 0;
		// a smooth scroll does not move with the clock of a test: take what the button asks for
		box[0].scrollTo = function(options) { this.scrollTop = options.top; };
		$('#back-to-top')[0].click();
		seen.scroll_after_the_arrow = box.scrollTop();

		await fetch('/switch');
		await wait(6500);
		seen.connection_by_itself = text('[data-live="connection"]');
		seen.ping_after_update = text($('[data-ping]').first().next('span'));
		seen.typed_after_update = $('#routes').val();
		seen.link_without_certificates = $('[data-live="https"] a[href^="https://nas."]').length;
		seen.warning_without_certificates = text('[data-live="https"]').indexOf('Not available') === 0;
		seen.buttons_without_certificates = $('[data-live="https_buttons"] button').map(function() { return $(this).text(); }).get();
		seen.never_reloaded = window.neverReloaded === true;

		// Enter in a field presses its own button
		var saves = 0;
		$('#save_routes').on('click',function(event) { event.preventDefault(); saves++; });
		$('#routes').trigger($.Event('keydown',{ key: 'Enter' }));
		seen.enter_saves = saves;

		var chooser = {};
		window.open = function() { return chooser; };
		$('#browse_send')[0].click();
		seen.chooser_writes_into = chooser.ifield ? chooser.ifield.id : '';

		// a server which does not answer
		window.fetch = function() { return Promise.reject(new Error('gone')); };
		$('[data-ping]').first()[0].click();
		await wait(200);
		seen.ping_without_server = text($('[data-ping]').first().next('span'));
		$('.ts-refresh').first()[0].click();
		await wait(200);
		seen.update_without_server = text('#refreshed');

		// the maintenance buttons, with answers made up here: nothing is upgraded
		var answers = { version: { used: '1.0.0',offered: '2.0.0' },package_version: { used: '-',offered: '-' },status: { state: 'current',log: 'Already up to date' } };
		seen.asked = [];
		window.fetch = function(url,options) {
			var action = options && options.body ? options.body.get('maintenance') : null;
			if(action) {
				seen.asked.push(action);
			}
			var reply = action ? answers[action] || {} : { information: 'fresh information',log: 'fresh log' };
			return Promise.resolve({ ok: true,json: function() { return Promise.resolve(reply); },text: function() { return Promise.resolve(document.documentElement.outerHTML); } });
		};
		window.confirm = function() { return false; };
		tab('maintenance');
		$('[data-ts-action="refresh"]')[0].click();
		await wait(300);
		seen.newer_version = text('#ts_version');
		$('[data-ts-action="uninstall"]')[0].click();
		$('[data-ts-action="upgrade"]')[0].click();
		await wait(1500);
		seen.progress = text('#ts_progress');

		tab('information');
		await wait(5500);
		seen.information_by_itself = text('#ts_information');
	} catch(error) {
		seen.error = String(error.stack || error);
	}
	$('<pre id="seen"></pre>').text(btoa(unescape(encodeURIComponent(JSON.stringify(seen))))).appendTo('body');
});
