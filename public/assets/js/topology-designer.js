(() => {
    'use strict';

    const boardEl = document.getElementById('tdBoard');
    const svgEl = document.getElementById('tdSvg');
    const hiddenInput = document.getElementById('topologiTemplateInput');
    const labelInput = document.getElementById('tdSelectedLabel');
    const statusText = document.getElementById('tdStatusText');
    const linksListEl = document.getElementById('tdLinksList');
    const linkCountEl = document.getElementById('tdLinkCount');
    const btnCableMode = document.getElementById('btnCableMode');
    const modeSelect = document.getElementById('modeTopologiSelect');

    if (!boardEl || !svgEl || !hiddenInput) return;

    const NODE_META = {
        isp:    { icon: 'bi-cloud-fill text-info', defaultLabel: 'Cloud / NAT ISP' },
        router: { icon: 'bi-router-fill text-primary', defaultLabel: 'Router MikroTik' },
        switch: { icon: 'bi-hdd-network text-light', defaultLabel: 'Switch' },
        pc:     { icon: 'bi-pc-display text-warning', defaultLabel: 'PC Client' },
        ap:     { icon: 'bi-wifi text-success', defaultLabel: 'Access Point' },
    };

    const DEFAULT_TEMPLATE = {
        nodes: [
            { id: 'isp-1', type: 'isp', label: 'Cloud / NAT ISP', x: 24, y: 120 },
            { id: 'router-1', type: 'router', label: 'Router MikroTik', x: 265, y: 110 },
            { id: 'pc-1', type: 'pc', label: 'PC Client 1', x: 525, y: 35 },
            { id: 'pc-2', type: 'pc', label: 'PC Client 2', x: 525, y: 205 },
        ],
        links: [
            { id: 'link-1', from: 'isp-1', fromPort: 'wan', to: 'router-1', toPort: 'ether1', connected: true },
            { id: 'link-2', from: 'router-1', fromPort: 'ether2', to: 'pc-1', toPort: 'eth0', connected: true },
            { id: 'link-3', from: 'router-1', fromPort: 'ether3', to: 'pc-2', toPort: 'eth0', connected: true },
        ],
    };

    function loadInitialState() {
        const raw = hiddenInput.value.trim();
        if (!raw) return structuredClone(DEFAULT_TEMPLATE);
        try {
            const parsed = JSON.parse(raw);
            if (Array.isArray(parsed.nodes) && parsed.nodes.length > 0 && parsed.nodes[0].x !== undefined) {
                return {
                    nodes: parsed.nodes.map((n, i) => ({
                        id: n.id || `node-${i + 1}`,
                        type: NODE_META[n.type] ? n.type : 'pc',
                        label: n.label || `Node ${i + 1}`,
                        x: Number(n.x) || 40 + (i * 120) % 520,
                        y: Number(n.y) || 40 + (i * 70) % 220,
                    })),
                    links: Array.isArray(parsed.links) ? parsed.links.map((l, i) => ({
                        id: l.id || `link-${i + 1}`,
                        from: l.from,
                        fromPort: l.fromPort || 'port1',
                        to: l.to,
                        toPort: l.toPort || 'port1',
                        connected: l.connected !== undefined ? Boolean(l.connected) : true,
                    })) : [],
                };
            }
        } catch {
            // fallback to default
        }
        return structuredClone(DEFAULT_TEMPLATE);
    }

    const designer = loadInitialState();
    let selectedNodeId = null;
    let cableMode = false;
    let cableSourceId = null;

    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function nextRouterPort(routerId) {
        const used = new Set();
        designer.links.forEach((l) => {
            if (l.from === routerId) used.add(l.fromPort);
            if (l.to === routerId) used.add(l.toPort);
        });
        for (const p of ['ether1', 'ether2', 'ether3', 'ether4', 'wlan1']) {
            if (!used.has(p)) return p;
        }
        return 'ether' + (used.size + 1);
    }

    function pickPortName(node, otherNode) {
        if (node.type === 'isp') return 'wan';
        if (node.type === 'pc') return 'eth0';
        if (node.type === 'ap') return 'wlan';
        if (node.type === 'switch') return 'port' + (designer.links.filter((l) => l.from === node.id || l.to === node.id).length + 1);
        if (node.type === 'router') {
            if (otherNode.type === 'isp') return 'ether1';
            return nextRouterPort(node.id);
        }
        return 'eth0';
    }

    function syncHiddenJson() {
        const isRakit = modeSelect?.value === 'rakit_sendiri';
        const payload = {
            nodes: designer.nodes.map((n) => ({
                id: n.id,
                type: n.type,
                label: n.label,
                x: Math.round(n.x),
                y: Math.round(n.y),
            })),
            links: designer.links.map((l) => ({
                ...l,
                connected: !isRakit,
            })),
        };
        hiddenInput.value = JSON.stringify(payload);
    }

    function renderLinks() {
        svgEl.innerHTML = '';
        designer.links.forEach((link) => {
            const nA = designer.nodes.find((n) => n.id === link.from);
            const nB = designer.nodes.find((n) => n.id === link.to);
            if (!nA || !nB) return;

            const x1 = nA.x + 73;
            const y1 = nA.y + 42;
            const x2 = nB.x + 73;
            const y2 = nB.y + 42;
            const mx = (x1 + x2) / 2;
            const my = (y1 + y2) / 2 - 8;

            const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            line.setAttribute('x1', String(x1));
            line.setAttribute('y1', String(y1));
            line.setAttribute('x2', String(x2));
            line.setAttribute('y2', String(y2));
            line.setAttribute('class', 'td-link-line');
            if (modeSelect?.value === 'rakit_sendiri') {
                line.setAttribute('stroke-dasharray', '6 5');
            }
            line.addEventListener('click', () => {
                designer.links = designer.links.filter((x) => x.id !== link.id);
                renderAll();
            });
            svgEl.appendChild(line);

            const text = document.createElementNS('http://www.w3.org/2000/svg', 'text');
            text.setAttribute('x', String(mx));
            text.setAttribute('y', String(my));
            text.setAttribute('text-anchor', 'middle');
            text.setAttribute('class', 'td-link-label');
            text.textContent = `${link.fromPort} ↔ ${link.toPort}`;
            svgEl.appendChild(text);
        });

        linkCountEl.textContent = String(designer.links.length);
        if (designer.links.length === 0) {
            linksListEl.innerHTML = '<span class="small text-muted">Belum ada kabel tersambung. Aktifkan "Mode Sambung Kabel" lalu klik 2 node.</span>';
        } else {
            linksListEl.innerHTML = designer.links.map((l) => {
                const nA = designer.nodes.find((n) => n.id === l.from);
                const nB = designer.nodes.find((n) => n.id === l.to);
                return `
                    <span class="badge bg-light text-dark border me-1 mb-1 py-1 px-2">
                        ${esc(nA?.label || l.from)} (<code>${esc(l.fromPort)}</code>) &harr; ${esc(nB?.label || l.to)} (<code>${esc(l.toPort)}</code>)
                        <button type="button" class="btn-close ms-1" style="font-size:0.55rem;" data-del-link="${esc(l.id)}" title="Hapus Kabel"></button>
                    </span>
                `;
            }).join('');
            linksListEl.querySelectorAll('[data-del-link]').forEach((b) => {
                b.addEventListener('click', () => {
                    designer.links = designer.links.filter((x) => x.id !== b.dataset.delLink);
                    renderAll();
                });
            });
        }
    }

    function renderAll() {
        boardEl.querySelectorAll('.td-node').forEach((el) => el.remove());

        designer.nodes.forEach((node) => {
            const meta = NODE_META[node.type] || NODE_META.pc;
            const el = document.createElement('div');
            el.className = 'td-node'
                + (node.id === selectedNodeId ? ' selected' : '')
                + (node.id === cableSourceId ? ' cable-source' : '');
            el.style.left = `${node.x}px`;
            el.style.top = `${node.y}px`;
            el.dataset.nodeId = node.id;

            el.innerHTML = `
                <button type="button" class="td-node-del" title="Hapus Node">&times;</button>
                <div class="fs-3 lh-1 mb-1"><i class="bi ${meta.icon}"></i></div>
                <div class="small fw-bold text-truncate">${esc(node.label)}</div>
                <div class="text-white-50" style="font-size:0.68rem;">${esc(node.type.toUpperCase())} (${Math.round(node.x)}, ${Math.round(node.y)})</div>
            `;

            el.querySelector('.td-node-del').addEventListener('click', (e) => {
                e.stopPropagation();
                designer.nodes = designer.nodes.filter((n) => n.id !== node.id);
                designer.links = designer.links.filter((l) => l.from !== node.id && l.to !== node.id);
                if (selectedNodeId === node.id) selectedNodeId = null;
                if (cableSourceId === node.id) cableSourceId = null;
                renderAll();
            });

            el.addEventListener('click', (e) => {
                e.stopPropagation();
                if (cableMode) {
                    handleCableClick(node.id);
                } else {
                    selectedNodeId = node.id;
                    labelInput.disabled = false;
                    labelInput.value = node.label;
                    renderAll();
                }
            });

            attachDrag(el, node);
            boardEl.appendChild(el);
        });

        const sel = designer.nodes.find((n) => n.id === selectedNodeId);
        if (!sel) {
            labelInput.value = '';
            labelInput.disabled = true;
        }

        renderLinks();
        syncHiddenJson();
    }

    function handleCableClick(nodeId) {
        if (!cableSourceId) {
            cableSourceId = nodeId;
            const src = designer.nodes.find((n) => n.id === nodeId);
            statusText.textContent = `Pilih node tujuan untuk disambungkan dari "${src?.label}"...`;
            renderAll();
            return;
        }
        if (cableSourceId === nodeId) {
            cableSourceId = null;
            statusText.textContent = 'Mode Sambung Kabel aktif: klik 2 node untuk menghubungkan.';
            renderAll();
            return;
        }

        const nA = designer.nodes.find((n) => n.id === cableSourceId);
        const nB = designer.nodes.find((n) => n.id === nodeId);
        if (nA && nB) {
            const exists = designer.links.some((l) =>
                (l.from === nA.id && l.to === nB.id) || (l.from === nB.id && l.to === nA.id)
            );
            if (!exists) {
                designer.links.push({
                    id: 'link-' + Date.now() + '-' + Math.floor(Math.random() * 100),
                    from: nA.id,
                    fromPort: pickPortName(nA, nB),
                    to: nB.id,
                    toPort: pickPortName(nB, nA),
                    connected: true,
                });
            }
        }
        cableSourceId = null;
        statusText.textContent = 'Kabel ditambahkan! Klik 2 node lain atau matikan Mode Sambung Kabel.';
        renderAll();
    }

    function attachDrag(el, node) {
        let dragging = false;
        let moved = false;
        let startX = 0;
        let startY = 0;
        let origX = 0;
        let origY = 0;

        const onStart = (clientX, clientY) => {
            if (cableMode) return;
            dragging = true;
            moved = false;
            startX = clientX;
            startY = clientY;
            origX = node.x;
            origY = node.y;
        };

        const onMove = (clientX, clientY) => {
            if (!dragging) return;
            const dx = clientX - startX;
            const dy = clientY - startY;
            if (Math.abs(dx) > 3 || Math.abs(dy) > 3) moved = true;
            node.x = Math.max(8, Math.min(720 - 154, origX + dx));
            node.y = Math.max(8, Math.min(340 - 92, origY + dy));
            el.style.left = `${node.x}px`;
            el.style.top = `${node.y}px`;
            renderLinks();
            syncHiddenJson();
        };

        const onEnd = () => {
            if (!dragging) return;
            dragging = false;
            if (moved) renderAll();
        };

        el.addEventListener('mousedown', (e) => {
            if (e.target.closest('.td-node-del')) return;
            onStart(e.clientX, e.clientY);
        });
        document.addEventListener('mousemove', (e) => onMove(e.clientX, e.clientY));
        document.addEventListener('mouseup', onEnd);

        el.addEventListener('touchstart', (e) => {
            if (e.target.closest('.td-node-del')) return;
            const t = e.touches[0];
            onStart(t.clientX, t.clientY);
        }, { passive: true });
        document.addEventListener('touchmove', (e) => {
            if (!dragging) return;
            const t = e.touches[0];
            onMove(t.clientX, t.clientY);
        }, { passive: true });
        document.addEventListener('touchend', onEnd);
    }

    // Toolbar buttons
    document.querySelectorAll('[data-add-node]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const type = btn.dataset.addNode;
            const meta = NODE_META[type] || NODE_META.pc;
            const count = designer.nodes.filter((n) => n.type === type).length + 1;
            const newNode = {
                id: `${type}-${Date.now().toString(36)}`,
                type,
                label: `${meta.defaultLabel} ${count}`,
                x: 40 + ((designer.nodes.length * 65) % 480),
                y: 35 + ((designer.nodes.length * 55) % 210),
            };
            designer.nodes.push(newNode);
            selectedNodeId = newNode.id;
            labelInput.disabled = false;
            labelInput.value = newNode.label;
            renderAll();
        });
    });

    btnCableMode?.addEventListener('click', () => {
        cableMode = !cableMode;
        cableSourceId = null;
        btnCableMode.className = cableMode
            ? 'btn btn-sm py-0 px-2 btn-success fw-semibold'
            : 'btn btn-sm py-0 px-2 btn-warning text-dark fw-semibold';
        btnCableMode.innerHTML = `<i class="bi bi-plug-fill me-1"></i>Mode Sambung Kabel: ${cableMode ? 'ON' : 'OFF'}`;
        statusText.textContent = cableMode
            ? 'Mode Sambung Kabel AKTIF: klik node asal lalu klik node tujuan.'
            : 'Seret node untuk mengatur posisi • Klik garis kabel untuk menghapus kabel.';
        renderAll();
    });

    document.getElementById('btnClearCables')?.addEventListener('click', () => {
        designer.links = [];
        renderAll();
    });

    labelInput?.addEventListener('input', () => {
        const node = designer.nodes.find((n) => n.id === selectedNodeId);
        if (!node) return;
        node.label = labelInput.value;
        const el = boardEl.querySelector(`[data-node-id="${node.id}"] .fw-bold`);
        if (el) el.textContent = node.label;
        syncHiddenJson();
    });

    modeSelect?.addEventListener('change', () => renderAll());

    document.getElementById('labDesignerForm')?.addEventListener('submit', () => {
        syncHiddenJson();
    });

    renderAll();
})();
