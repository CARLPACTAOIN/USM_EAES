/* Eventia landing entrance: waits until the first view can be presented whole, measures where the
   sweeping curve meets each element, and hands over to the scroll cue. The guest layout owns the
   hold and its upper bound. Styles: landing.css. */
(() => {
    const root = document.documentElement;
    const entrance = window.eventiaEntrance;
    if (!entrance || entrance.opened) return;

    const gate = document.querySelector('.gate');
    const panel = gate?.querySelector('.gate-panel');
    const finish = () => {
        root.classList.replace('enter', 'entered') && root.classList.remove('enter-go');
        entrance.finish();
    };
    if (!panel) {
        entrance.open(false);
        return;
    }

    function measure() {
        const wide = matchMedia('(min-width: 1024px)').matches;
        const seam = gate.querySelector(`.seam-${wide ? 'side' : 'top'}:not(.seam-sweep)`);
        const path = seam.querySelector('.seam-gold');
        const box = seam.getBoundingClientRect();
        const length = path.getTotalLength();
        const points = Array.from({ length: 61 }, (_, i) => path.getPointAtLength(length * i / 60))
            .map(({ x, y }) => wide ? [box.top + y / 800 * box.height, box.left + x / 160 * box.width]
                : [box.left + x / 800 * box.width, box.top + y / 80 * box.height]);
        /* Where the curve stands at a given height (or, on small screens, across) */
        const edgeAt = along => {
            const found = points.findIndex(point => point[0] >= along);
            const i = found < 0 ? 60 : Math.max(1, found);
            const [p0, e0] = points[i - 1], [p1, e1] = points[i];
            return e0 + (e1 - e0) * Math.min(1, Math.max(0, (along - p0) / (p1 - p0)));
        };
        const size = panel.getBoundingClientRect();
        const travel = wide ? size.width + box.width : size.height + box.height;
        panel.style.setProperty('--travel', `${travel}px`);
        panel.querySelectorAll('.brand, h1, .gate-lead, .google-button, .sign-in-help, .descend-label').forEach(element => {
            const r = element.getBoundingClientRect();
            const [near, far, origin] = wide ? [r.top, r.bottom, r.left] : [r.left, r.right, r.top];
            element.style.setProperty('--edge', `${edgeAt((near + far) / 2) - origin}px`);
            const samples = Array.from({ length: 11 }, (_, i) => near - 20 + (far - near + 40) * i / 10);
            const shape = shift => {
                const vertex = (along, across) => (wide ? [across, along] : [along, across]).map(v => `${v.toFixed(1)}px`).join(' ');
                return `polygon(${vertex(-20, -20)}, ${samples.map(along => vertex(along - near, edgeAt(along) - origin + shift)).join(', ')}, ${vertex(far - near + 20, -20)})`;
            };
            element.style.setProperty('--clip-from', shape(0));
            element.style.setProperty('--clip-to', shape(travel));
        });
    }

    function go() {
        if (entrance.opened) return;
        measure();
        entrance.open(true);
        const running = () => document.getAnimations().filter(animation => animation.animationName?.startsWith('enter-'));
        Promise.allSettled(running().map(animation => animation.finished)).then(finish);
        /* Someone already acting should not wait for it; keyboard focus needs the controls at once */
        const hurry = () => running().forEach(animation => animation.updatePlaybackRate(3.5));
        ['wheel', 'touchstart', 'pointerdown'].forEach(type => addEventListener(type, event => entrance.acting(event) && hurry(), { passive: true }));
        addEventListener('keydown', event => entrance.acting(event) && finish());
        addEventListener('resize', () => root.classList.contains('enter') && finish(), { once: true });
    }

    /* Two consecutive frames with the same geometry: nothing is still moving the layout */
    const frame = () => new Promise(requestAnimationFrame);
    const geometry = () => [gate, panel, ...panel.querySelectorAll('.brand, h1, .google-button')]
        .flatMap(element => Object.values(element.getBoundingClientRect().toJSON())).join();
    async function stable() {
        for (let before = null, now; ; before = now) {
            await frame();
            now = geometry();
            if (now === before || entrance.opened) return;
        }
    }

    const photo = gate.querySelector('.gate-photo img');
    const mark = gate.querySelector('.brand img');
    const still = scrollY > 8 || gate.querySelector('.sign-in-error') || !root.classList.contains('enter');
    /* Only what the first view shows. Without the photograph there is nothing to open on. */
    Promise.all([photo.decode(), entrance.fonts, mark.decode().catch(() => {})])
        .then(stable)
        .then(() => still ? entrance.open(false) : go())
        .catch(() => entrance.open(false));
})();

/* Eventia landing story: one lap of the USM oval, driven by native scroll position.
   The static section stays in place unless the visitor allows motion and everything fits. */
(() => {
    const lap = document.querySelector('.lap');
    const inner = lap?.querySelector('.lap-inner');
    const scene = lap?.querySelector('.lap-photo');
    const photo = scene?.querySelector('img');
    const story = scene?.querySelector('.story');
    if (!story) return;

    const camera = story.querySelector('.story-camera');
    const track = story.querySelector('.story-track');
    const line = story.querySelector('.story-line');
    const head = lap.querySelector('.story-head');
    const tint = story.querySelector('.story-tint');
    const ground = story.querySelector('.story-ground');
    const seam = lap.querySelector('.seam-side .seam-gold');
    const descend = document.querySelector('.descend');
    const flags = [...story.querySelectorAll('.story-flag')];
    const list = lap.querySelector('.stages');
    const stages = [...list.children];
    const wide = matchMedia('(min-width: 1024px)');
    const allowed = matchMedia('(prefers-reduced-motion: no-preference) and (min-height: 540px)');

    const PHOTO_W = 1400, PHOTO_H = 787.5, SAMPLES = 480;
    const LAP = track.getAttribute('d');
    const EXIT = { wide: 'C900 653 1120 735 1460 600', small: 'C850 653 930 690 930 780L930 1150' };
    const STOP_AT = [.07, .28, .5, .72, .93];         // share of the lap
    const STOP_SCROLL = [.13, .29, .45, .61, .77];    // share of the pinned scroll
    const START = .03, END = .92;

    const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
    const mix = (a, b, t) => a + (b - a) * t;
    const smooth = t => t * t * (3 - 2 * t);
    const ramp = (v, a, b) => smooth(clamp((v - a) / (b - a)));
    /* Settles at each stop without ever stalling under the finger */
    const between = (v, xs, ys) => {
        if (v <= xs[0]) return ys[0];
        for (let i = 1; i < xs.length; i++) {
            if (v <= xs[i]) {
                const t = (v - xs[i - 1]) / (xs[i] - xs[i - 1]);
                return mix(ys[i - 1], ys[i], mix(t, smooth(t), .86));
            }
        }
        return ys[ys.length - 1];
    };

    let on = false, frame = 0, last = 0, shown = 0, target = 0;
    let top = 0, pin = 1, vh = 1, W = 1, H = 1, cover = 1, rest = 1, seamW = 1;
    let total = 1, stops = [], points = [], stopPoints = [], fills = [], state = null;

    const at = length => {
        const f = clamp(length / total) * SAMPLES;
        const i = Math.min(SAMPLES - 1, Math.floor(f));
        return { x: mix(points[i].x, points[i + 1].x, f - i), y: mix(points[i].y, points[i + 1].y, f - i) };
    };
    const seamPoint = share => {
        const point = seam.getPointAtLength(seam.getTotalLength() * share);
        return { x: W - seamW + point.x * seamW / 160, y: point.y * H / 800 };
    };
    const progress = () => clamp((scrollY - top) / pin, -vh / pin, 1 + vh / pin);

    function measure() {
        line.setAttribute('d', LAP + EXIT[wide.matches ? 'wide' : 'small']);
        total = line.getTotalLength();
        points = Array.from({ length: SAMPLES + 1 }, (_, i) => line.getPointAtLength(total * i / SAMPLES));
        const lapLength = track.getTotalLength();
        stops = STOP_AT.map(share => share * lapLength);
        stopPoints = stops.map(at);
        line.style.strokeDasharray = total;

        W = scene.clientWidth;
        H = scene.clientHeight;
        vh = inner.offsetHeight;
        seamW = seam.ownerSVGElement.clientWidth || 1;
        cover = Math.max(W / PHOTO_W, H / PHOTO_H);
        /* The wide shot frames the whole oval where it can; the ground below it fades into green */
        rest = Math.min(1, Math.max(W * .86 / 1040, H * (wide.matches ? .74 : .78) / PHOTO_H) / cover);
        photo.style.width = `${PHOTO_W * cover}px`;
        photo.style.height = `${PHOTO_H * cover}px`;
        top = lap.getBoundingClientRect().top + scrollY;
        pin = Math.max(1, lap.offsetHeight - vh);

        const height = list.clientHeight || 1;
        fills = wide.matches ? stages.map(li => li.offsetTop / (height - 14)) : stages.map((_, i) => (i + .5) / 5);
    }

    function render(s) {
        const big = wide.matches;
        const p = clamp(s);
        const keys = [START, ...STOP_SCROLL, END];
        const length = between(p, keys, [0, ...stops, total]);
        const point = at(length);

        /* Camera: arrive wide, move in, travel with the line, pull back for the whole lap */
        const leaving = ramp(p, .79, END);
        const close = ramp(p, .02, .14) * (1 - leaving);
        const arrive = 1 - ramp(s, -vh / pin, 0);
        const zoom = mix(rest + arrive * .14, big ? 1.62 : 1.3, close);
        const k = cover * zoom;
        const look = at(Math.min(total, length + 50));
        const cx = mix(big ? 610 : mix(600, 780, leaving), (point.x + look.x) / 2, close);
        const cy = mix(PHOTO_H / 2, (point.y + look.y) / 2, close);
        const x = clamp(W * (big ? .455 : .5) - cx * k, W - PHOTO_W * k, 0);
        const y = clamp(H * .5 - cy * k, Math.min(0, H - PHOTO_H * k), 0);

        photo.style.transform = `translate3d(${x}px, ${y}px, 0) scale(${zoom})`;
        ground.style.transform = `translate3d(0, ${y + PHOTO_H * k}px, 0)`;
        ground.style.opacity = clamp((H - y - PHOTO_H * k) / 24);
        camera.setAttribute('transform', `translate(${x} ${y}) scale(${k})`);
        line.style.strokeDashoffset = total - length;
        line.style.strokeWidth = (big ? 8 : 6) / k;
        track.style.strokeWidth = 2 / k;

        /* The marker leaves the gate's indicator, rides the seam in, then crosses to the track */
        const ride = clamp((s * pin / vh + 1 - .08) / .92);
        const cross = ramp(p, 0, START);
        const entry = big ? seamPoint(ride * .5) : { x: W / 2, y: mix(-20, H * .34, ride) };
        head.setAttribute('transform', `translate(${mix(entry.x, x + point.x * k, cross)} ${mix(entry.y, y + point.y * k, cross)})`);
        head.style.opacity = ride > 0 && p < END ? 1 : 0;
        tint.style.opacity = mix(.6, .5 * close, ramp(p, 0, .14));

        let reached = -1;
        stopPoints.forEach((stop, i) => {
            if (length >= stops[i] - 2) reached = i;
            flags[i].style.transform = `translate3d(${x + stop.x * k}px, ${y + stop.y * k}px, 0)`;
        });
        list.style.setProperty('--fill', between(p, keys, [0, ...fills, big ? fills[4] : 1]));

        const complete = p >= END;
        if (state === `${reached}${complete}`) return;
        state = `${reached}${complete}`;
        lap.toggleAttribute('data-complete', complete);
        const now = Math.max(reached, 0);
        stages.forEach((li, i) => {
            li.dataset.state = i < now ? 'done' : i > now ? 'next' : reached < 0 ? 'now waiting' : 'now';
            flags[i].dataset.state = i > reached ? 'next' : i === reached ? 'now' : 'done';
        });
    }

    function tick(time) {
        /* Damping hides wheel steps; the page itself always scrolls natively */
        const dt = last ? Math.min(64, time - last) : 16;
        last = time;
        shown += (target - shown) * (1 - Math.exp(-dt / 85));
        if (Math.abs(target - shown) < .0002) shown = target;
        render(shown);
        frame = shown === target ? 0 : requestAnimationFrame(tick);
    }

    function update() {
        if (!on) return;
        target = progress();
        if (Math.abs(target - shown) > .5) shown = target;
        if (!frame) {
            last = 0;
            frame = requestAnimationFrame(tick);
        }
    }

    function setup() {
        cancelAnimationFrame(frame);
        frame = 0;
        lap.classList.add('is-story');
        on = allowed.matches && inner.scrollHeight <= inner.clientHeight + 2;
        if (!on) {
            lap.classList.remove('is-story');
            lap.removeAttribute('data-complete');
            photo.removeAttribute('style');
            return;
        }
        measure();
        list.style.setProperty('--end', fills[4]);
        state = null;
        shown = target = progress();
        render(shown);
    }

    /* Arrive as the line starts to move, so the first thing seen is the story beginning */
    descend?.addEventListener('click', event => {
        if (!on || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        history.pushState(null, '', '#lap');
        lap.focus({ preventScroll: true });
        scrollTo({ top: top + pin * .07, behavior: 'smooth' });
    });
    /* Coming back to the gate replays the cue */
    addEventListener('scroll', () => {
        if (scrollY > innerHeight * .6) {
            descend?.classList.add('is-away');
            document.documentElement.classList.remove('entered');
        }
        else if (scrollY < 8) descend?.classList.remove('is-away');
    }, { passive: true });

    if (allowed.matches) {
        /* Decode before the scene arrives so its first frame does not hitch, but never while the gate is opening */
        (window.eventiaEntrance?.done ?? Promise.resolve()).then(() => {
            photo.loading = 'eager';
            photo.decode?.().catch(() => {});
        });
    }

    let width = innerWidth, height = innerHeight, pending = 0;
    addEventListener('scroll', update, { passive: true });
    addEventListener('resize', () => {
        /* Ignore a mobile address bar collapsing: the scene is sized in svh */
        if (innerWidth === width && width < 1024 && Math.abs(innerHeight - height) < 130) return;
        clearTimeout(pending);
        pending = setTimeout(() => {
            width = innerWidth;
            height = innerHeight;
            setup();
        }, 120);
    });
    allowed.addEventListener('change', setup);
    setup();
    window.eventiaEntrance?.fonts.then(setup);
})();
