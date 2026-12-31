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
	} catch(error) {
		seen.error = String(error.stack || error);
	}
	$('<pre id="seen"></pre>').text(btoa(unescape(encodeURIComponent(JSON.stringify(seen))))).appendTo('body');
});
