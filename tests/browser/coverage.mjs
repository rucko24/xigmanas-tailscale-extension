// opens the page in Chrome as the test does, and also writes which lines of its JavaScript ran (lcov).
// Usage: node coverage.mjs <chrome> <url> <profile folder> <script on disk> <lcov report> [chrome options]
import { spawn } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';

const [chrome,url,profile,script,report,...options] = process.argv.slice(2);
const wait = (milliseconds) => new Promise((done) => setTimeout(done,milliseconds));
const browser = spawn(chrome,['--headless=new','--disable-gpu','--no-first-run','--window-size=1200,800',
	'--remote-debugging-port=0',`--user-data-dir=${profile}`,...options,'about:blank'],{ stdio: 'ignore' });

// the innermost range around a place tells how often it ran
function lines(source,functions) {
	const ranges = functions.flatMap((item) => item.ranges);
	const found = [];
	let offset = 0, comment = false;
	source.split('\n').forEach((line,index) => {
		const code = line.trim();
		const start = offset;
		offset += line.length + 1;
		if(comment || code.startsWith('/*')) {
			comment = !code.includes('*/');
			return;
		}
//		only what can run: no comments and no lines which only open or close a block
		if(code === '' || code.startsWith('//') || /^(?:[{}()\[\];,]|else|try|finally)*$/.test(code.replace(/\s/g,''))) {
			return;
		}
		const at = start + line.search(/[A-Za-z0-9_$'"]/);
		let inner = null;
		for(const range of ranges) {
			if(range.startOffset <= at && at < range.endOffset && (!inner || range.endOffset - range.startOffset < inner.endOffset - inner.startOffset)) {
				inner = range;
			}
		}
		found.push(`DA:${index + 1},${inner ? inner.count : 0}`);
	});
	return found;
}

try {
	let port;
	for(let i = 0; !port && i < 100; i++) {
		await wait(100);
		try { port = readFileSync(`${profile}/DevToolsActivePort`,'utf8').split('\n')[0]; } catch {}
	}
	const targets = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
	const socket = new WebSocket(targets.find((target) => target.type === 'page').webSocketDebuggerUrl);
	await new Promise((done,failed) => { socket.onopen = done; socket.onerror = failed; });
	let last = 0;
	const pending = new Map();
	const send = (method,params = {}) => new Promise((done,failed) => {
		pending.set(++last,{ done,failed });
		socket.send(JSON.stringify({ id: last,method,params }));
	});
	socket.onmessage = (event) => {
		const message = JSON.parse(event.data);
		if(message.method === 'Page.javascriptDialogOpening') {
			send('Page.handleJavaScriptDialog',{ accept: true });
		}
		const call = pending.get(message.id);
		if(call) {
			pending.delete(message.id);
			message.error ? call.failed(new Error(message.error.message)) : call.done(message.result);
		}
	};
	await send('Page.enable');
	await send('Profiler.enable');
	await send('Profiler.startPreciseCoverage',{ callCount: true,detailed: true });
	await send('Page.navigate',{ url });
	let seen = '';
	for(let i = 0; !seen && i < 600; i++) {
		await wait(100);
		const answer = await send('Runtime.evaluate',{ expression: "document.getElementById('seen')?.textContent || ''",returnByValue: true }).catch(() => null);
		seen = answer?.result.value || '';
	}
	const { result } = await send('Profiler.takePreciseCoverage');
	const mine = result.find((item) => item.url.split('?')[0].endsWith('/ext/tailscale/tailscale.js'));
	if(mine) {
		writeFileSync(report,['TN:',`SF:${script}`,...lines(readFileSync(script,'utf8'),mine.functions),'end_of_record',''].join('\n'));
	}
	process.stdout.write(`<pre id="seen">${seen}</pre>`);
} finally {
	browser.kill();
	await new Promise((done) => browser.exitCode === null ? browser.once('exit',done) : done());
}
process.exit(0);
