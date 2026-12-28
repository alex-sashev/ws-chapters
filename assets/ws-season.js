/**
 * Holiday season (1.0.27): lights under the menu and falling snow, every year from 7 December 00:00
 * until 7 January 00:00 Central European Time. The dates are worked out here, in the visitor's browser,
 * so a page kept in a cache still starts and stops on time. Settings come from seasonal-greeting.php
 * (window.wsSeason: mode auto/on/off, start and end as "MM-DD", img = the plugin's assets folder).
 * To preview another day: add ?ws_season=2027-12-24 to any page address.
 * The snow sits in the background (1.0.28): it shows on the page and section backgrounds but is
 * cut away wherever there is text, a picture, a button, a box or the menu, so it passes behind them.
 * Text is cut out line by line, tight to the words (1.0.29). In the footer and in the home page
 * greeting the snow falls over everything.
 */
(function () {
	'use strict';
	var cfg = window.wsSeason || {};
	if (cfg.mode === 'off') return;

	function mdNow() {
		var asked = /[?&]ws_season=(\d{4})-(\d{2})-(\d{2})/.exec(location.search);
		if (asked) return asked[2] + '-' + asked[3];
		try {
			var parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Berlin', month: '2-digit', day: '2-digit' }).formatToParts(new Date());
			var m = '', d = '';
			parts.forEach(function (p) { if (p.type === 'month') m = p.value; if (p.type === 'day') d = p.value; });
			return m + '-' + d;
		} catch (e) {
			var n = new Date();
			return ('0' + (n.getMonth() + 1)).slice(-2) + '-' + ('0' + n.getDate()).slice(-2);
		}
	}
	var md = mdNow();
	var on = cfg.mode === 'on' || (md >= (cfg.start || '12-07') || md < (cfg.end || '01-07'));
	if (!on) return;

	var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

	// Lights: hung from the bottom edge of the (sticky) header, so they stay with the menu.
	var header = document.querySelector('.ws-header');
	if (header) {
		var lights = document.createElement('div');
		lights.className = 'ws-lights';
		lights.setAttribute('aria-hidden', 'true');
		lights.style.setProperty('--ws-lights-wire', 'url("' + cfg.img + 'season-lights-wire.svg")');
		lights.style.setProperty('--ws-lights-a', 'url("' + cfg.img + 'season-lights-a.svg")');
		lights.style.setProperty('--ws-lights-b', 'url("' + cfg.img + 'season-lights-b.svg")');
		header.appendChild(lights);
	}

	// Snow: dots, small chain sprockets and snowflakes with a gold sprocket at the centre.
	var canvas = document.createElement('canvas');
	canvas.className = 'ws-snow';
	canvas.setAttribute('aria-hidden', 'true');
	document.body.appendChild(canvas);
	var ctx = canvas.getContext('2d');
	if (!ctx) return;

	function sprocket(r, teeth, tooth) {
		var p = new Path2D(), w = Math.PI / teeth, i, a;
		for (i = 0; i < teeth; i++) {
			a = (2 * Math.PI * i) / teeth;
			[[a - w * 0.55, r], [a - w * 0.3, r + tooth], [a + w * 0.3, r + tooth], [a + w * 0.55, r]].forEach(function (q, j) {
				var x = q[1] * Math.cos(q[0]), y = q[1] * Math.sin(q[0]);
				if (i === 0 && j === 0) p.moveTo(x, y); else p.lineTo(x, y);
			});
		}
		p.closePath();
		// Holes (cut out with the even-odd rule): the centre and five round ones.
		p.moveTo(r * 0.36, 0); p.arc(0, 0, r * 0.36, 0, 2 * Math.PI);
		for (i = 0; i < 5; i++) {
			a = (2 * Math.PI * i) / 5 - Math.PI / 2;
			var cx = r * 0.62 * Math.cos(a), cy = r * 0.62 * Math.sin(a);
			p.moveTo(cx + r * 0.15, cy); p.arc(cx, cy, r * 0.15, 0, 2 * Math.PI);
		}
		return p;
	}
	var BIG = sprocket(14, 12, 5), SMALL = sprocket(10, 10, 4);
	var ARMS = new Path2D();
	(function () {
		for (var i = 0; i < 6; i++) {
			var a = (Math.PI / 3) * i - Math.PI / 2;
			ARMS.moveTo(21 * Math.cos(a), 21 * Math.sin(a)); ARMS.lineTo(46 * Math.cos(a), 46 * Math.sin(a));
			[[30, 8], [38, 6]].forEach(function (b) {
				var px = b[0] * Math.cos(a), py = b[0] * Math.sin(a);
				[-1, 1].forEach(function (sg) {
					var c = a + (sg * Math.PI) / 4;
					ARMS.moveTo(px, py); ARMS.lineTo(px + b[1] * Math.cos(c), py + b[1] * Math.sin(c));
				});
			});
		}
	})();

	// What the snow passes behind: text, pictures, form fields, buttons and anything with its own
	// background or border (cards, boxes), except section-wide backgrounds, which the snow falls on.
	var TEXT = /^(P|H1|H2|H3|H4|H5|H6|LI|BLOCKQUOTE|FIGCAPTION|LABEL|DT|DD|TD|TH|PRE|ADDRESS)$/;
	var MEDIA = /^(IMG|SVG|VIDEO|IFRAME|PICTURE|INPUT|SELECT|TEXTAREA|BUTTON|TABLE|OBJECT|EMBED)$/;
	var solids = [];
	function isSolid(el, cs) {
		var tag = el.tagName.toUpperCase();
		if (MEDIA.test(tag)) return true;
		if (TEXT.test(tag)) return el.textContent.trim() !== '' ? 'text' : false;
		var r = el.getBoundingClientRect();
		if (r.width === 0 || r.height === 0) return false;
		var bg = cs.backgroundColor, painted = (bg && bg !== 'transparent' && !/,\s*0\)$/.test(bg)) || cs.backgroundImage !== 'none';
		var framed = parseFloat(cs.borderTopWidth) > 0 && cs.borderTopStyle !== 'none' && parseFloat(cs.borderLeftWidth) > 0;
		if (!painted && !framed) return false;
		return r.width < document.documentElement.clientWidth * 0.9; // a full-width section is background
	}
	var OPEN = 'footer, .ws-footer, .ws-season'; // the snow falls over these whole
	function bareText(el) {
		for (var n = el.firstChild; n; n = n.nextSibling) {
			if (n.nodeType === 3 && n.nodeValue.trim() !== '') return true;
		}
		return false;
	}
	function collect() {
		var found = [];
		(function walk(el) {
			for (var c = el.firstElementChild; c; c = c.nextElementSibling) {
				if (c === canvas || c.className === 'ws-lights' || /^(SCRIPT|STYLE|NOSCRIPT|TEMPLATE|LINK|META)$/i.test(c.tagName)) continue;
				if (c.matches && c.matches(OPEN)) continue;
				var cs = getComputedStyle(c);
				if (cs.display === 'none' || cs.visibility === 'hidden') continue;
				var kind = c === header ? true : isSolid(c, cs);
				if (kind) {
					found.push({ el: c, text: kind === 'text', r: parseFloat(cs.borderTopLeftRadius) || 0 });
				} else {
					if (bareText(c)) found.push({ el: c, text: true, r: 0 }); // words straight in a box
					walk(c);
				}
			}
		})(document.body);
		solids = found;
	}
	var range = document.createRange();
	function cutOut() {
		ctx.save();
		ctx.globalCompositeOperation = 'destination-out';
		ctx.globalAlpha = 1;
		ctx.shadowColor = 'transparent';
		ctx.fillStyle = '#000';
		ctx.beginPath();
		solids.forEach(function (s) {
			var b = s.el.getBoundingClientRect();
			if (b.bottom < 0 || b.top > h || b.width === 0 || b.height === 0) return;
			if (s.text) { // only the lines of words, not the empty width of the block
				range.selectNodeContents(s.el);
				var lines = range.getClientRects();
				for (var i = 0; i < lines.length; i++) {
					var l = lines[i];
					if (l.width > 0 && l.height > 0) ctx.rect(l.left - 2, l.top, l.width + 4, l.height);
				}
				return;
			}
			if (s.r && ctx.roundRect) ctx.roundRect(b.left, b.top, b.width, b.height, Math.min(s.r, b.height / 2));
			else ctx.rect(b.left, b.top, b.width, b.height);
		});
		ctx.fill();
		ctx.restore();
	}

	var w, h, flakes = [], last = 0;
	function size() {
		var r = Math.min(window.devicePixelRatio || 1, 2), oldW = w;
		w = window.innerWidth; h = window.innerHeight;
		canvas.width = w * r; canvas.height = h * r;
		ctx.setTransform(r, 0, 0, r, 0, 0);
		if (w === oldW) return; // phones resize when the address bar hides: keep the same flakes
		flakes = [];
		for (var i = 0, n = Math.min(45, Math.round(w / 24)); i < n; i++) {
			var k = Math.random();
			flakes.push({
				kind: k < 0.2 ? 'big' : k < 0.5 ? 'small' : 'dot',
				x: Math.random() * w, y: Math.random() * h, s: Math.random(), p: Math.random() * 6.3,
			});
		}
		if (still) draw(0);
	}
	function draw(dt) {
		ctx.clearRect(0, 0, w, h);
		ctx.shadowColor = 'rgba(0,0,0,.35)'; // keeps the snow visible on the white pages too
		ctx.shadowBlur = 3;
		flakes.forEach(function (f) {
			f.y += dt * (18 + f.s * 26);
			f.p += dt * 0.7;
			if (f.y > h + 40) { f.y = -40; f.x = Math.random() * w; }
			var x = f.x + Math.sin(f.p) * 16;
			ctx.globalAlpha = 0.5 + f.s * 0.4;
			ctx.save();
			ctx.translate(x, f.y);
			if (f.kind === 'dot') {
				ctx.fillStyle = '#F6F3EC';
				ctx.beginPath(); ctx.arc(0, 0, 1.5 + f.s * 2, 0, 2 * Math.PI); ctx.fill();
			} else if (f.kind === 'small') {
				var ss = (9 + f.s * 4) / 14;
				ctx.rotate(f.p * 0.5); ctx.scale(ss, ss);
				ctx.fillStyle = '#F6F3EC'; ctx.fill(SMALL, 'evenodd');
			} else {
				var bs = (22 + f.s * 10) / 46;
				ctx.rotate(Math.sin(f.p) * 0.45); ctx.scale(bs, bs);
				ctx.strokeStyle = '#F6F3EC'; ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.stroke(ARMS);
				ctx.fillStyle = '#E3C77A'; ctx.fill(BIG, 'evenodd');
			}
			ctx.restore();
		});
		cutOut();
	}
	collect();
	size();
	window.addEventListener('resize', function () { collect(); size(); });
	window.addEventListener('load', collect);
	setTimeout(collect, 2500); // late images and content
	if (still) { // reduce motion: the snow stays where it is
		window.addEventListener('scroll', function () { draw(0); }, { passive: true });
		return;
	}
	requestAnimationFrame(function tick(t) {
		if (!document.hidden) draw(Math.min(0.05, (t - last) / 1000));
		last = t;
		requestAnimationFrame(tick);
	});
})();
