/**
 * The graph of a vault's people (app/ViewModels/Vaults/ContactGraph.php draws the tree). Each place
 * gets its own slice of the circle around the owner, so an opened place never sends its lines back
 * across the middle. Places and groups open on demand; a person is a link to their page.
 */
const SVG = 'http://www.w3.org/2000/svg';
const PALETTE = ['#2563eb', '#db2777', '#059669', '#ea580c', '#7c3aed', '#0891b2', '#ca8a04', '#4f46e5', '#65a30d', '#be123c'];
const LABEL_GAP = 13;

export default (tree, labels) => ({
    tree,
    labels,
    query: '',
    status: '',
    opened: new Set(),
    hits: new Set(),
    found: [],
    cursor: 0,
    view: { x: 0, y: 0, k: 0.8 },
    panning: null,

    init() {
        this.prepare(this.tree, null, 0);
        this.tree.children.forEach((place, index) => {
            const colour = place.key === 'place:outliers' ? '#dc2626' : place.key === 'place:unplaced' ? '#8a91a0' : PALETTE[index % PALETTE.length];
            this.walk(place, (node) => (node.colour = colour));
        });
        this.render();
        this.resetView();
    },

    prepare(node, parent, depth) {
        node.parent = parent;
        node.depth = depth;
        (node.children ?? []).forEach((child) => this.prepare(child, node, depth + 1));
    },

    walk(node, visit) {
        visit(node);
        (node.children ?? []).forEach((child) => this.walk(child, visit));
    },

    shownChildren(node) {
        return node.depth === 0 || this.opened.has(node.key) ? node.children ?? [] : [];
    },

    shownLeaves(node) {
        const children = this.shownChildren(node);

        return children.length === 0 ? [node] : children.flatMap((child) => this.shownLeaves(child));
    },

    layout() {
        const places = this.tree.children;
        const weights = places.map((place) => Math.max(1, this.shownLeaves(place).length));
        const total = weights.reduce((sum, weight) => sum + weight, 0);
        const smallest = Math.min(0.5, ((2 * Math.PI) / Math.max(places.length, 1)) * 0.6);
        let slices = weights.map((weight) => Math.min(3.5, Math.max(smallest, (2 * Math.PI * weight) / total)));
        const scale = (2 * Math.PI) / slices.reduce((sum, slice) => sum + slice, 0);
        slices = slices.map((slice) => slice * scale);

        let start = 0;
        let ring = 400;

        places.forEach((place, index) => {
            const slice = slices[index];
            const pad = slice * 0.08;
            const leaves = this.shownLeaves(place);
            leaves.forEach((leaf, position) => {
                leaf.angle = start + pad + ((position + 0.5) / leaves.length) * (slice - 2 * pad);
            });
            this.settle(place);

            const perDepth = {};
            this.walkShown(place, (node) => {
                if (node.depth >= 2) {
                    perDepth[node.depth] = (perDepth[node.depth] ?? 0) + 1;
                }
            });
            Object.values(perDepth).forEach((count) => (ring = Math.max(ring, (count * LABEL_GAP) / (slice * 0.84))));
            start += slice;
        });

        const radii = [0, 210, ring, ring + 180, ring + 340];
        this.walkShown(this.tree, (node) => {
            node.radius = radii[Math.min(node.depth, 4)];
            node.x = node.radius * Math.cos((node.angle ?? 0) - Math.PI / 2);
            node.y = node.radius * Math.sin((node.angle ?? 0) - Math.PI / 2);
        });
    },

    settle(node) {
        const children = this.shownChildren(node);

        if (children.length === 0) {
            return node.angle;
        }

        const angles = children.map((child) => this.settle(child));
        node.angle = (Math.min(...angles) + Math.max(...angles)) / 2;

        return node.angle;
    },

    walkShown(node, visit) {
        visit(node);
        this.shownChildren(node).forEach((child) => this.walkShown(child, visit));
    },

    render() {
        this.layout();
        const scene = this.$refs.scene;
        scene.replaceChildren();

        const links = this.make('g', { fill: 'none', 'stroke-width': 1.3, 'stroke-opacity': 0.45 });
        const nodes = this.make('g');
        scene.append(links, nodes);

        this.walkShown(this.tree, (node) => {
            if (node.parent) {
                links.append(this.make('path', { d: this.curve(node.parent, node), stroke: node.colour }));
            }

            nodes.append(this.drawNode(node));
        });
    },

    curve(from, to) {
        const middle = (from.radius + to.radius) / 2;
        const point = (angle, radius) => `${radius * Math.cos(angle - Math.PI / 2)},${radius * Math.sin(angle - Math.PI / 2)}`;

        const fromAngle = from.depth === 0 ? to.angle : from.angle;

        return `M${from.x},${from.y}C${point(fromAngle, middle)} ${point(to.angle, middle)} ${to.x},${to.y}`;
    },

    drawNode(node) {
        const isPerson = node.kind === 'person';
        const closed = !isPerson && node.depth > 0 && !this.opened.has(node.key) && (node.children ?? []).length > 0;
        const size = node.depth === 0 ? 22 : isPerson ? 4.5 : Math.max(7, Math.min(20, 5 + Math.sqrt(node.count) * 1.6));

        const element = isPerson
            ? this.make('a', { href: node.url, 'data-turbo': 'true' })
            : this.make('g', node.depth === 0 ? {} : { tabindex: 0, role: 'button', 'aria-expanded': String(!closed) });
        element.setAttribute('transform', `translate(${node.x},${node.y})`);
        element.style.cursor = 'pointer';

        const title = this.make('title');
        title.textContent = isPerson ? [node.name, ...(node.categories ?? [])].join(' · ') : `${node.name}: ${node.count} ${this.labels.contacts}${closed ? `. ${this.labels.open}` : ''}`;
        element.append(title);

        element.append(this.make('circle', {
            r: size,
            fill: isPerson ? (this.hits.has(node.key) ? '#f59e0b' : node.colour) : closed ? node.colour : 'var(--color-card)',
            stroke: node.depth === 0 ? 'var(--color-action-primary)' : node.colour,
            'stroke-width': isPerson ? 0 : 2.5,
            ...(node.depth === 0 ? { fill: 'var(--color-action-primary)' } : {}),
        }));

        if (closed && size >= 10) {
            const count = this.make('text', { 'text-anchor': 'middle', dy: '0.35em', fill: '#fff', 'font-size': 10 });
            count.textContent = node.count;
            element.append(count);
        }

        const label = this.make('text', {
            dy: '0.32em',
            'font-size': node.depth <= 1 ? 13 : 11,
            'font-weight': node.depth <= 1 || this.hits.has(node.key) ? 600 : 400,
            fill: this.hits.has(node.key) ? '#d97706' : node.depth <= 1 ? 'var(--color-ink)' : 'var(--color-body)',
            stroke: 'var(--color-card)',
            'stroke-width': 3,
            'paint-order': 'stroke',
        });
        label.textContent = node.depth === 0 ? node.name : isPerson ? this.shortName(node) : closed ? `${node.name} (${node.count})` : node.name;

        if (node.depth === 0) {
            label.setAttribute('text-anchor', 'middle');
            label.setAttribute('transform', 'translate(0,40)');
        } else {
            const flipped = node.angle > Math.PI;
            label.setAttribute('text-anchor', flipped ? 'end' : 'start');
            label.setAttribute('transform', `rotate(${(node.angle * 180) / Math.PI - 90}) translate(${size + 5},0) rotate(${flipped ? 180 : 0})`);
        }
        element.append(label);

        if (!isPerson && node.depth > 0) {
            const toggle = (event) => {
                event.preventDefault();
                this.toggle(node);
            };
            element.addEventListener('click', toggle);
            element.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    toggle(event);
                }
            });
        }

        return element;
    },

    shortName(node) {
        const shown = new Set();
        for (let ancestor = node.parent; ancestor; ancestor = ancestor.parent) {
            shown.add(ancestor.name);
        }
        const [first, ...rest] = node.name.split(',').map((part) => part.trim());

        return [first, ...rest.filter((part) => !shown.has(part))].join(', ');
    },

    make(name, attributes = {}) {
        const element = document.createElementNS(SVG, name);
        Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));

        return element;
    },

    toggle(node) {
        this.opened.has(node.key) ? this.opened.delete(node.key) : this.opened.add(node.key);
        this.render();
    },

    expandAll() {
        this.walk(this.tree, (node) => node.depth > 0 && (node.children ?? []).length > 0 && this.opened.add(node.key));
        this.render();
    },

    collapseAll() {
        this.opened.clear();
        this.render();
        this.resetView();
    },

    apply() {
        this.$refs.scene.setAttribute('transform', `translate(${this.view.x},${this.view.y}) scale(${this.view.k})`);
    },

    resetView() {
        const box = this.$refs.canvas.getBoundingClientRect();
        this.view = { x: box.width / 2, y: box.height / 2, k: 0.8 };
        this.apply();
    },

    zoomAt(event) {
        const box = this.$refs.canvas.getBoundingClientRect();
        const pointX = event.clientX - box.left;
        const pointY = event.clientY - box.top;
        const k = Math.min(4, Math.max(0.15, this.view.k * (event.deltaY < 0 ? 1.15 : 1 / 1.15)));
        this.view.x = pointX - ((pointX - this.view.x) * k) / this.view.k;
        this.view.y = pointY - ((pointY - this.view.y) * k) / this.view.k;
        this.view.k = k;
        this.apply();
    },

    startPan(event) {
        if (event.target.closest('a, [role="button"]')) {
            return;
        }
        this.panning = { x: event.clientX - this.view.x, y: event.clientY - this.view.y };
        event.currentTarget.setPointerCapture(event.pointerId);
    },

    pan(event) {
        if (!this.panning) {
            return;
        }
        this.view.x = event.clientX - this.panning.x;
        this.view.y = event.clientY - this.panning.y;
        this.apply();
    },

    endPan() {
        this.panning = null;
    },

    focusOn(node) {
        const box = this.$refs.canvas.getBoundingClientRect();
        this.view = { x: box.width / 2 - node.x * 1.4, y: box.height / 2 - node.y * 1.4, k: 1.4 };
        this.apply();
    },

    search() {
        const query = this.query.trim().toLowerCase();
        this.hits = new Set();
        this.found = [];
        this.cursor = 0;
        this.opened.clear();

        if (query === '') {
            this.status = '';
            this.render();
            this.resetView();

            return;
        }

        this.walk(this.tree, (node) => {
            if (node.kind === 'person' && node.name.toLowerCase().includes(query)) {
                this.hits.add(node.key);
                this.found.push(node);
                for (let ancestor = node.parent; ancestor; ancestor = ancestor.parent) {
                    this.opened.add(ancestor.key);
                }
            }
        });
        this.render();

        if (this.found.length === 0) {
            this.status = this.labels.noMatch;
            this.resetView();

            return;
        }

        this.next();
    },

    next() {
        if (this.found.length === 0) {
            return;
        }
        const node = this.found[this.cursor % this.found.length];
        this.cursor += 1;
        this.status = this.labels.position.replace(':current', String(((this.cursor - 1) % this.found.length) + 1)).replace(':total', String(this.found.length));
        this.focusOn(node);
    },
});
