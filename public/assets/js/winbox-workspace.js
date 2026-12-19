(() => {
    'use strict';

    const BOOT = window.WINBOX_BOOT || {};
    let csrfToken = BOOT.csrf?.token || '';
    const csrfHeader = BOOT.csrf?.header || 'X-CSRF-TOKEN';

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------
    function parseJsonSafe(raw, fallback) {
        if (raw === null || raw === undefined || raw === '') return structuredClone(fallback);
        if (typeof raw !== 'string') return raw;
        try {
            const parsed = JSON.parse(raw);
            return parsed ?? structuredClone(fallback);
        } catch {
            return structuredClone(fallback);
        }
    }

    function esc(val) {
        return String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function nextId(arr) {
        if (!Array.isArray(arr) || arr.length === 0) return 1;
        return Math.max(...arr.map((x) => Number(x.id) || 0)) + 1;
    }

    function ipToInt(ip) {
        const parts = String(ip || '').trim().split('.').map(Number);
        if (parts.length !== 4 || parts.some((p) => Number.isNaN(p) || p < 0 || p > 255)) return null;
        return (((parts[0] << 24) >>> 0) + ((parts[1] << 16) >>> 0) + ((parts[2] << 8) >>> 0) + (parts[3] >>> 0)) >>> 0;
    }

    function intToIp(num) {
        return [
            (num >>> 24) & 255,
            (num >>> 16) & 255,
            (num >>> 8) & 255,
            num & 255,
        ].join('.');
    }

    function calcNetwork(cidr) {
        const [ip, prefixStr] = String(cidr || '').split('/');
        const prefix = Number(prefixStr);
        const ipInt = ipToInt(ip);
        if (ipInt === null || Number.isNaN(prefix) || prefix < 0 || prefix > 32) return '';
        const mask = prefix === 0 ? 0 : (~0 << (32 - prefix)) >>> 0;
        return intToIp((ipInt & mask) >>> 0);
    }

    function cidrContains(cidr, targetIp) {
        const [ip, prefixStr] = String(cidr || '').split('/');
        const prefix = Number(prefixStr);
        const netInt = ipToInt(ip);
        const tgtInt = ipToInt(targetIp);
        if (netInt === null || tgtInt === null || Number.isNaN(prefix) || prefix < 0 || prefix > 32) return false;
        const mask = prefix === 0 ? 0 : (~0 << (32 - prefix)) >>> 0;
        return ((netInt & mask) >>> 0) === ((tgtInt & mask) >>> 0);
    }

    function isValidIpRange(range) {
        if (!String(range || '').includes('-')) return false;
        const [start, end] = String(range).split('-').map((s) => s.trim());
        const sInt = ipToInt(start);
        const eInt = ipToInt(end);
        return sInt !== null && eInt !== null && sInt <= eInt;
    }

    function isValidMaxLimit(limit) {
        return /^\d+[kKmMgG]?\/\d+[kKmMgG]?$/.test(String(limit || '').trim());
    }

    function isValidQueueTarget(target) {
        const t = String(target || '').trim();
        if (!t) return false;
        if (ipToInt(t) !== null) return true;
        if (calcNetwork(t)) return true;
        return state.interfaces.some((i) => i.name === t);
    }

    function showToast(message, type = 'success') {
        const container = document.getElementById('winboxToastContainer');
        if (!container) return;
        const bg = type === 'error' ? 'text-bg-danger' : type === 'warning' ? 'text-bg-warning' : 'text-bg-success';
        const icon = type === 'error' ? 'bi-exclamation-triangle-fill' : type === 'warning' ? 'bi-info-circle-fill' : 'bi-check-circle-fill';
        const el = document.createElement('div');
        el.className = `toast align-items-center ${bg} border-0 shadow`;
        el.setAttribute('role', 'alert');
        el.innerHTML = `
            <div class="d-flex">
                <div class="toast-body small fw-medium"><i class="bi ${icon} me-2"></i>${esc(message)}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        `;
        container.appendChild(el);
        const toast = new bootstrap.Toast(el, { delay: 3200 });
        toast.show();
        el.addEventListener('hidden.bs.toast', () => el.remove());
    }

    // -------------------------------------------------------------------------
    // Router State Normalization
    // -------------------------------------------------------------------------
    function buildStateFromConfig(cfg) {
        const rawIfaces = parseJsonSafe(cfg.interfaces_json, []);
        const interfaces = (Array.isArray(rawIfaces) && rawIfaces.length ? rawIfaces : [
            { id: 1, name: 'ether1', type: 'ether', mtu: 1500, wan_mode: 'static', comment: 'WAN / ISP', running: true, disabled: false },
            { id: 2, name: 'ether2', type: 'ether', mtu: 1500, comment: 'LAN Client', running: true, disabled: false },
            { id: 3, name: 'ether3', type: 'ether', mtu: 1500, comment: 'LAN 2', running: false, disabled: false },
            { id: 4, name: 'wlan1', type: 'wlan', mtu: 1500, comment: 'Wireless AP', running: false, disabled: true },
        ]).map((item, idx) => ({
            id: Number(item.id) || idx + 1,
            name: item.name || `ether${idx + 1}`,
            type: item.type || 'ether',
            mtu: Number(item.mtu) || 1500,
            wan_mode: item.wan_mode || 'static',
            comment: item.comment || '',
            running: item.running !== undefined ? Boolean(item.running) : (item.status !== 'disabled'),
            disabled: Boolean(item.disabled),
        }));

        const ipAddresses = parseJsonSafe(cfg.ip_addresses_json, []).map((item, idx) => ({
            id: Number(item.id) || idx + 1,
            address: item.address || '',
            network: item.network || calcNetwork(item.address),
            interface: item.interface || (interfaces[0]?.name || 'ether1'),
            comment: item.comment || '',
            disabled: Boolean(item.disabled),
        }));

        const routes = parseJsonSafe(cfg.routes_json, []).map((item, idx) => ({
            id: Number(item.id) || idx + 1,
            dst_address: item.dst_address || '0.0.0.0/0',
            gateway: item.gateway || '',
            distance: Number(item.distance) || 1,
            routing_table: item.routing_table || 'main',
            comment: item.comment || '',
            disabled: Boolean(item.disabled),
        }));

        const dhcpPools = parseJsonSafe(cfg.dhcp_pools_json, []).map((item, idx) => ({
            id: Number(item.id) || idx + 1,
            name: item.name || `dhcp_pool${idx + 1}`,
            ranges: item.ranges || item.addresses || '',
            next_pool: item.next_pool || 'none',
            disabled: Boolean(item.disabled),
        }));

        const rawDhcp = parseJsonSafe(cfg.dhcp_servers_json, { servers: [], networks: [], leases: [] });
        let dhcpServers = [];
        let dhcpNetworks = [];
        let dhcpLeases = [];
        if (Array.isArray(rawDhcp)) {
            dhcpServers = rawDhcp;
        } else {
            dhcpServers = Array.isArray(rawDhcp.servers) ? rawDhcp.servers : [];
            dhcpNetworks = Array.isArray(rawDhcp.networks) ? rawDhcp.networks : [];
            dhcpLeases = Array.isArray(rawDhcp.leases) ? rawDhcp.leases : [];
        }

        const rawFw = parseJsonSafe(cfg.firewall_nat_json, { nat: [], filter: [] });
        let firewallNat = [];
        let firewallFilter = [];
        if (Array.isArray(rawFw)) {
            firewallNat = rawFw;
        } else {
            firewallNat = Array.isArray(rawFw.nat) ? rawFw.nat : [];
            firewallFilter = Array.isArray(rawFw.filter) ? rawFw.filter : [];
        }

        const queues = parseJsonSafe(cfg.queues_json, []).map((item, idx) => ({
            id: Number(item.id) || idx + 1,
            name: item.name || `queue${idx + 1}`,
            target: item.target || '',
            max_limit: item.max_limit || '10M/10M',
            priority: item.priority || '8/8',
            comment: item.comment || '',
            disabled: Boolean(item.disabled),
        }));

        return {
            identity: cfg.identity || 'MikroTik',
            interfaces,
            ipAddresses,
            routes,
            dhcpPools,
            dhcpServers: dhcpServers.map((s, i) => ({
                id: Number(s.id) || i + 1,
                name: s.name || `dhcp${i + 1}`,
                interface: s.interface || 'ether2',
                lease_time: s.lease_time || '10m',
                address_pool: s.address_pool || '',
                disabled: Boolean(s.disabled),
            })),
            dhcpNetworks: dhcpNetworks.map((n, i) => ({
                id: Number(n.id) || i + 1,
                address: n.address || '',
                gateway: n.gateway || '',
                dns_server: n.dns_server || '8.8.8.8',
                comment: n.comment || '',
                disabled: Boolean(n.disabled),
            })),
            dhcpLeases: dhcpLeases.map((l, i) => ({
                id: Number(l.id) || i + 1,
                address: l.address || '',
                mac_address: l.mac_address || '08:00:27:AA:BB:01',
                host_name: l.host_name || 'PC-Client',
                server: l.server || 'dhcp1',
                status: l.status || 'bound',
                disabled: Boolean(l.disabled),
            })),
            firewallNat: firewallNat.map((f, i) => ({
                id: Number(f.id) || i + 1,
                chain: f.chain || 'srcnat',
                src_address: f.src_address || '',
                out_interface: f.out_interface || 'ether1',
                action: f.action || 'masquerade',
                to_addresses: f.to_addresses || '',
                comment: f.comment || '',
                disabled: Boolean(f.disabled),
            })),
            firewallFilter: firewallFilter.map((f, i) => ({
                id: Number(f.id) || i + 1,
                chain: f.chain || 'forward',
                src_address: f.src_address || '',
                dst_address: f.dst_address || '',
                protocol: f.protocol || 'tcp',
                dst_port: f.dst_port || '',
                action: f.action || 'accept',
                comment: f.comment || '',
                disabled: Boolean(f.disabled),
            })),
            queues,
            topology: normalizeTopology(parseJsonSafe(cfg.topologi_json, null)),
        };
    }

    function normalizeTopology(raw) {
        const labTpl = parseJsonSafe(BOOT.lab?.topologi_template_json, null);
        const mode = raw?.mode || BOOT.lab?.mode_topologi || 'terhubung';

        const defaultNodes = (Array.isArray(labTpl?.nodes) && labTpl.nodes.length)
            ? labTpl.nodes
            : [
                { id: 'isp-1', type: 'isp', label: 'Cloud / NAT ISP', x: 24, y: 115 },
                { id: 'router-1', type: 'router', label: 'Router MikroTik', x: 260, y: 105 },
                { id: 'pc-1', type: 'pc', label: 'PC Client 1', x: 520, y: 30 },
                { id: 'pc-2', type: 'pc', label: 'PC Client 2', x: 520, y: 195 },
            ];

        const defaultLinks = (Array.isArray(labTpl?.links) && labTpl.links.length)
            ? labTpl.links.map((l, i) => ({
                id: l.id || `link-${i + 1}`,
                from: l.from,
                fromPort: l.fromPort || 'eth0',
                to: l.to,
                toPort: l.toPort || 'eth0',
                connected: mode === 'rakit_sendiri' ? false : (l.connected !== undefined ? Boolean(l.connected) : true),
            }))
            : [
                { id: 'link-1', from: 'isp-1', fromPort: 'wan', to: 'router-1', toPort: 'ether1', connected: mode !== 'rakit_sendiri' },
                { id: 'link-2', from: 'router-1', fromPort: 'ether2', to: 'pc-1', toPort: 'eth0', connected: mode !== 'rakit_sendiri' },
                { id: 'link-3', from: 'router-1', fromPort: 'ether3', to: 'pc-2', toPort: 'eth0', connected: mode !== 'rakit_sendiri' },
            ];

        const nodes = (Array.isArray(raw?.nodes) && raw.nodes.length) ? raw.nodes : defaultNodes;
        const links = Array.isArray(raw?.links) ? raw.links : defaultLinks;

        const pcs = {};
        let pcIdx = 0;
        nodes.filter((n) => n.type === 'pc').forEach((n) => {
            pcIdx += 1;
            const savedPc = raw?.pcs?.[n.id] || (pcIdx === 1 ? raw?.pcs?.pc1 : pcIdx === 2 ? raw?.pcs?.pc2 : null) || {};
            pcs[n.id] = {
                name: savedPc.name || n.label || `PC Client ${pcIdx}`,
                mode: savedPc.mode || (pcIdx === 1 ? 'dhcp' : 'static'),
                ip: savedPc.ip || '',
                mask: savedPc.mask || (pcIdx === 1 ? '' : '255.255.255.0'),
                gateway: savedPc.gateway || '',
                dns: savedPc.dns || (pcIdx === 1 ? '' : '8.8.8.8'),
                mac: savedPc.mac || `08:00:27:AA:10:0${pcIdx}`,
            };
        });

        const switches = {};
        let swIdx = 0;
        nodes.filter((n) => n.type === 'switch').forEach((n) => {
            swIdx += 1;
            const savedSw = raw?.switches?.[n.id] || {};
            const defaultPorts = Array.from({ length: 8 }, (_, idx) => {
                const portNum = idx + 1;
                return {
                    name: `port${portNum}`,
                    enabled: true,
                    mode: portNum === 1 ? 'trunk' : 'access',
                    vlanId: 1,
                    comment: portNum === 1 ? 'Uplink' : '',
                };
            });
            switches[n.id] = {
                name: savedSw.name || n.label || `Switch ${swIdx}`,
                vlanEnabled: Boolean(savedSw.vlanEnabled),
                mgmtIp: savedSw.mgmtIp || '',
                ports: Array.isArray(savedSw.ports) && savedSw.ports.length
                    ? savedSw.ports.map((p, idx) => ({
                        name: p.name || `port${idx + 1}`,
                        enabled: p.enabled !== undefined ? Boolean(p.enabled) : true,
                        mode: p.mode === 'trunk' ? 'trunk' : 'access',
                        vlanId: Math.min(4094, Math.max(1, Number(p.vlanId) || 1)),
                        comment: p.comment || '',
                    }))
                    : defaultPorts,
            };
        });

        const aps = {};
        let apIdx = 0;
        nodes.filter((n) => n.type === 'ap').forEach((n) => {
            apIdx += 1;
            const savedAp = raw?.aps?.[n.id] || {};
            aps[n.id] = {
                name: savedAp.name || n.label || `Access Point ${apIdx}`,
                enabled: savedAp.enabled !== undefined ? Boolean(savedAp.enabled) : true,
                mode: ['ap_bridge', 'repeater', 'router'].includes(savedAp.mode) ? savedAp.mode : 'ap_bridge',
                ssid: savedAp.ssid || 'SMKN1-LAB-WIFI',
                security: savedAp.security === 'open' ? 'open' : 'wpa2-psk',
                password: savedAp.password !== undefined ? String(savedAp.password) : 'smkn1kemlagi',
                band: savedAp.band === '5ghz' ? '5ghz' : '2.4ghz',
                channel: Number(savedAp.channel) || (savedAp.band === '5ghz' ? 36 : 6),
                ipMode: savedAp.ipMode === 'static' ? 'static' : 'dhcp',
                ip: savedAp.ip || '',
                mask: savedAp.mask || '255.255.255.0',
                gateway: savedAp.gateway || '',
            };
        });

        return { mode, nodes, links, pcs, switches, aps };
    }

    function prefixToMask(prefix) {
        const p = Number(prefix);
        if (Number.isNaN(p) || p < 0 || p > 32) return '255.255.255.0';
        const maskInt = p === 0 ? 0 : (~0 << (32 - p)) >>> 0;
        return intToIp(maskInt);
    }

    function maskToPrefix(mask) {
        const m = ipToInt(mask);
        if (m === null) return 24;
        let bits = 0;
        for (let i = 31; i >= 0; i--) {
            if ((m >>> i) & 1) bits += 1;
            else break;
        }
        return bits;
    }

    let state = buildStateFromConfig(BOOT.config || {});

    function serializeStateForServer() {
        return {
            identity: state.identity,
            interfaces_json: state.interfaces,
            ip_addresses_json: state.ipAddresses,
            routes_json: state.routes,
            dhcp_pools_json: state.dhcpPools,
            dhcp_servers_json: {
                servers: state.dhcpServers,
                networks: state.dhcpNetworks,
                leases: state.dhcpLeases,
            },
            firewall_nat_json: {
                nat: state.firewallNat,
                filter: state.firewallFilter,
            },
            queues_json: state.queues,
            topologi_json: state.topology,
        };
    }

    // -------------------------------------------------------------------------
    // Window Manager
    // -------------------------------------------------------------------------
    const WINDOW_DEFS = {
        'topology':       { title: 'Topologi Jaringan Interaktif', icon: 'bi-diagram-3-fill', w: 780, h: 455 },
        'pc-client-1':    { title: 'Mini PC Client 1 (ether2)', icon: 'bi-pc-display', w: 540, h: 400 },
        'pc-client-2':    { title: 'Mini PC Client 2 (ether3)', icon: 'bi-pc-display', w: 540, h: 400 },
        'lab-info':       { title: 'Instruksi & Soal Lab', icon: 'bi-journal-text', w: 620, h: 400 },
        'interfaces':     { title: 'Interface List', icon: 'bi-ethernet', w: 680, h: 380 },
        'ip-addresses':   { title: 'Address List (IP -> Addresses)', icon: 'bi-123', w: 700, h: 380 },
        'ip-dhcp-server': { title: 'DHCP Server', icon: 'bi-diagram-3', w: 760, h: 430 },
        'ip-pool':        { title: 'IP Pool', icon: 'bi-layers', w: 640, h: 360 },
        'ip-routes':      { title: 'Route List (IP -> Routes)', icon: 'bi-signpost-split', w: 720, h: 400 },
        'ip-firewall':    { title: 'Firewall (NAT & Filter Rules)', icon: 'bi-shield-lock', w: 780, h: 430 },
        'queues':         { title: 'Simple Queues', icon: 'bi-speedometer2', w: 720, h: 380 },
        'system-identity':{ title: 'System Identity', icon: 'bi-tag', w: 460, h: 260 },
        'terminal':       { title: 'New Terminal (RouterOS CLI)', icon: 'bi-terminal-fill', w: 740, h: 430 },
        'tools-ping':     { title: 'Ping Test (Tools -> Ping)', icon: 'bi-activity', w: 620, h: 420 },
    };

    const openWindows = new Map(); // key -> { el, minimized, maximized, subtab, selectedId }
    let zCounter = 20;
    let cascadeOffset = 0;

    const canvasEl = document.getElementById('winbox-canvas');
    const taskbarEl = document.getElementById('winbox-taskbar');
    const emptyStateEl = document.getElementById('canvas-empty-state');

    function updateEmptyState() {
        const anyVisible = Array.from(openWindows.values()).some((w) => !w.minimized);
        if (emptyStateEl) {
            emptyStateEl.style.display = anyVisible ? 'none' : 'flex';
        }
    }

    function syncSidebarActive(focusedKey) {
        document.querySelectorAll('[data-winbox-open]').forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.winboxOpen === focusedKey);
        });
    }

    function renderTaskbar() {
        if (!taskbarEl) return;
        if (openWindows.size === 0) {
            taskbarEl.innerHTML = '<span class="text-secondary small px-2">Klik menu di sebelah kiri untuk membuka jendela konfigurasi...</span>';
            return;
        }
        let html = '';
        openWindows.forEach((win, key) => {
            const def = WINDOW_DEFS[key];
            const isActive = win.el.classList.contains('wb-focused') && !win.minimized;
            html += `
                <div class="wb-task-tab ${isActive ? 'active' : ''}" data-task-key="${key}">
                    <i class="bi ${def.icon}"></i>
                    <span>${esc(def.title)}</span>
                    <i class="bi bi-x-lg wb-tab-close" data-task-close="${key}" title="Tutup"></i>
                </div>
            `;
        });
        taskbarEl.innerHTML = html;

        taskbarEl.querySelectorAll('.wb-task-tab').forEach((tab) => {
            tab.addEventListener('click', (e) => {
                if (e.target.dataset.taskClose) {
                    closeWindow(e.target.dataset.taskClose);
                    return;
                }
                const k = tab.dataset.taskKey;
                const w = openWindows.get(k);
                if (!w) return;
                if (w.minimized) {
                    w.minimized = false;
                    w.el.classList.remove('wb-minimized');
                }
                focusWindow(k);
            });
        });
    }

    function focusWindow(key) {
        const win = openWindows.get(key);
        if (!win) return;
        zCounter += 1;
        openWindows.forEach((w) => w.el.classList.remove('wb-focused'));
        win.el.classList.add('wb-focused');
        win.el.style.zIndex = String(zCounter);
        syncSidebarActive(key);
        renderTaskbar();
        updateEmptyState();
    }

    function closeWindow(key) {
        const win = openWindows.get(key);
        if (!win) return;
        win.el.remove();
        openWindows.delete(key);
        const remaining = Array.from(openWindows.keys());
        if (remaining.length > 0) {
            focusWindow(remaining[remaining.length - 1]);
        } else {
            syncSidebarActive(null);
            renderTaskbar();
            updateEmptyState();
        }
    }

    function openWindow(key) {
        if (!WINDOW_DEFS[key]) return;

        // Close mobile offcanvas if open
        const mobileOffcanvasEl = document.getElementById('mobileSidebar');
        if (mobileOffcanvasEl) {
            const inst = bootstrap.Offcanvas.getInstance(mobileOffcanvasEl);
            if (inst) inst.hide();
        }

        if (openWindows.has(key)) {
            const existing = openWindows.get(key);
            existing.minimized = false;
            existing.el.classList.remove('wb-minimized');
            focusWindow(key);
            renderWindowContent(key);
            return;
        }

        const def = WINDOW_DEFS[key];
        const el = document.createElement('div');
        el.className = 'wb-window';
        el.dataset.winKey = key;

        const left = 18 + (cascadeOffset * 28) % 180;
        const top = 16 + (cascadeOffset * 24) % 120;
        cascadeOffset += 1;

        el.style.width = `${def.w}px`;
        el.style.height = `${def.h}px`;
        el.style.left = `${left}px`;
        el.style.top = `${top}px`;

        el.innerHTML = `
            <div class="wb-win-header">
                <div class="wb-win-title">
                    <i class="bi ${def.icon}"></i>
                    <span>${esc(def.title)}</span>
                </div>
                <div class="wb-win-controls">
                    <button type="button" class="wb-win-btn wb-btn-min" title="Minimize"><i class="bi bi-dash-lg"></i></button>
                    <button type="button" class="wb-win-btn wb-btn-max d-none d-lg-inline-flex" title="Maximize"><i class="bi bi-square"></i></button>
                    <button type="button" class="wb-win-btn wb-btn-close" title="Close"><i class="bi bi-x-lg"></i></button>
                </div>
            </div>
            <div class="wb-win-body"></div>
        `;

        canvasEl.appendChild(el);

        const defaultSubtab = key === 'ip-dhcp-server' ? 'dhcp' : key === 'ip-firewall' ? 'nat' : null;
        openWindows.set(key, {
            el,
            minimized: false,
            maximized: false,
            subtab: defaultSubtab,
            selectedId: null,
        });

        el.addEventListener('mousedown', () => focusWindow(key));
        el.querySelector('.wb-btn-close').addEventListener('click', (e) => {
            e.stopPropagation();
            closeWindow(key);
        });
        el.querySelector('.wb-btn-min').addEventListener('click', (e) => {
            e.stopPropagation();
            const w = openWindows.get(key);
            w.minimized = true;
            el.classList.add('wb-minimized');
            el.classList.remove('wb-focused');
            renderTaskbar();
            updateEmptyState();
        });
        el.querySelector('.wb-btn-max').addEventListener('click', (e) => {
            e.stopPropagation();
            const w = openWindows.get(key);
            w.maximized = !w.maximized;
            el.classList.toggle('wb-maximized', w.maximized);
        });

        enableDrag(el, key);
        focusWindow(key);
        renderWindowContent(key);
    }

    function enableDrag(winEl, key) {
        const header = winEl.querySelector('.wb-win-header');
        let dragging = false;
        let startX = 0;
        let startY = 0;
        let origLeft = 0;
        let origTop = 0;

        header.addEventListener('mousedown', (e) => {
            if (window.innerWidth < 992) return;
            if (e.target.closest('.wb-win-controls')) return;
            const w = openWindows.get(key);
            if (w && w.maximized) return;
            dragging = true;
            startX = e.clientX;
            startY = e.clientY;
            origLeft = winEl.offsetLeft;
            origTop = winEl.offsetTop;
            focusWindow(key);
            e.preventDefault();
        });

        document.addEventListener('mousemove', (e) => {
            if (!dragging) return;
            const nextLeft = Math.max(0, origLeft + (e.clientX - startX));
            const nextTop = Math.max(0, origTop + (e.clientY - startY));
            winEl.style.left = `${nextLeft}px`;
            winEl.style.top = `${nextTop}px`;
        });

        document.addEventListener('mouseup', () => {
            dragging = false;
        });
    }

    function refreshAllOpenWindows() {
        syncAllPcDhcp();
        openWindows.forEach((_, key) => {
            if (key !== 'terminal' && key !== 'tools-ping' && key !== 'pc-client-1' && key !== 'pc-client-2') {
                renderWindowContent(key);
            } else if (key === 'pc-client-1' || key === 'pc-client-2') {
                const w = openWindows.get(key);
                if (w && (w.subtab || 'ip') === 'ip') {
                    renderWindowContent(key);
                }
            }
        });
        const idBadge = document.getElementById('header-router-identity');
        if (idBadge) idBadge.textContent = state.identity;
        document.querySelectorAll('.wb-terminal-prompt').forEach((p) => {
            p.textContent = `[admin@${state.identity}] >`;
        });
    }

    // -------------------------------------------------------------------------
    // Reusable Toolbar + Table Renderer
    // -------------------------------------------------------------------------
    function renderTableModule(bodyEl, key, opts) {
        const win = openWindows.get(key);
        const { items, columns, onAdd, onEdit, onToggle, onDelete, extraToolbarHtml = '', footerNote = '' } = opts;
        const selected = items.find((x) => x.id === win.selectedId) || null;
        if (!selected) win.selectedId = null;

        const hasSelection = Boolean(selected);
        const isDynamic = Boolean(selected && selected._dynamic);

        bodyEl.innerHTML = `
            ${opts.subtabsHtml || ''}
            <div class="wb-toolbar">
                <div class="wb-toolbar-group">
                    <button type="button" class="wb-tb-btn" data-act="add" title="Add (+)">
                        <i class="bi bi-plus-lg text-primary"></i><span>Add</span>
                    </button>
                    <button type="button" class="wb-tb-btn" data-act="edit" ${!hasSelection || isDynamic ? 'disabled' : ''} title="Edit">
                        <i class="bi bi-pencil-square text-info"></i><span>Edit</span>
                    </button>
                    <button type="button" class="wb-tb-btn" data-act="enable" ${!hasSelection || isDynamic ? 'disabled' : ''} title="Enable">
                        <i class="bi bi-check-lg text-success"></i><span>Enable</span>
                    </button>
                    <button type="button" class="wb-tb-btn" data-act="disable" ${!hasSelection || isDynamic ? 'disabled' : ''} title="Disable">
                        <i class="bi bi-x-lg text-warning"></i><span>Disable</span>
                    </button>
                    <button type="button" class="wb-tb-btn" data-act="delete" ${!hasSelection || isDynamic ? 'disabled' : ''} title="Delete (-)">
                        <i class="bi bi-dash-lg text-danger"></i><span>Delete</span>
                    </button>
                    ${extraToolbarHtml}
                </div>
                <span class="small text-muted">${items.length} item(s)</span>
            </div>
            <div class="flex-grow-1 overflow-auto">
                <table class="wb-table">
                    <thead>
                        <tr>
                            <th style="width:48px;">Flags</th>
                            ${columns.map((c) => `<th>${esc(c.label)}</th>`).join('')}
                        </tr>
                    </thead>
                    <tbody>
                        ${items.length === 0
                            ? `<tr><td colspan="${columns.length + 1}" class="text-center text-muted py-4">Belum ada data. Klik tombol <strong>+ Add</strong> untuk menambahkan.</td></tr>`
                            : items.map((item) => {
                                const isSel = item.id === win.selectedId;
                                const isDis = Boolean(item.disabled);
                                const flagText = typeof opts.flagFn === 'function' ? opts.flagFn(item) : (isDis ? 'X' : '');
                                return `
                                    <tr data-row-id="${esc(item.id)}" class="${isSel ? 'wb-row-selected' : ''} ${isDis ? 'wb-row-disabled' : ''}">
                                        <td class="wb-flag ${isDis ? 'text-danger' : 'text-primary'}">${esc(flagText)}</td>
                                        ${columns.map((c) => `<td>${c.render ? c.render(item) : esc(item[c.field] ?? '')}</td>`).join('')}
                                    </tr>
                                `;
                            }).join('')}
                    </tbody>
                </table>
            </div>
            <div class="wb-win-footer">
                <span>${footerNote || 'Tip: Klik baris untuk memilih, double-click untuk Edit.'}</span>
                <span>Flags: X=disabled, R=running, D=dynamic</span>
            </div>
        `;

        // Bind subtabs if present
        bodyEl.querySelectorAll('[data-subtab]').forEach((btn) => {
            btn.addEventListener('click', () => {
                win.subtab = btn.dataset.subtab;
                win.selectedId = null;
                renderWindowContent(key);
            });
        });

        // Bind row click & double-click
        bodyEl.querySelectorAll('tbody tr[data-row-id]').forEach((tr) => {
            tr.addEventListener('click', () => {
                const rawId = tr.dataset.rowId;
                win.selectedId = Number.isNaN(Number(rawId)) ? rawId : Number(rawId);
                renderWindowContent(key);
            });
            tr.addEventListener('dblclick', () => {
                const rawId = tr.dataset.rowId;
                const found = items.find((x) => String(x.id) === String(rawId));
                if (found && !found._dynamic && onEdit) onEdit(found);
            });
        });

        // Bind toolbar actions
        bodyEl.querySelector('[data-act="add"]')?.addEventListener('click', () => onAdd && onAdd());
        bodyEl.querySelector('[data-act="edit"]')?.addEventListener('click', () => selected && !isDynamic && onEdit && onEdit(selected));
        bodyEl.querySelector('[data-act="enable"]')?.addEventListener('click', () => selected && !isDynamic && onToggle && onToggle(selected, false));
        bodyEl.querySelector('[data-act="disable"]')?.addEventListener('click', () => selected && !isDynamic && onToggle && onToggle(selected, true));
        bodyEl.querySelector('[data-act="delete"]')?.addEventListener('click', () => selected && !isDynamic && onDelete && onDelete(selected));

        if (opts.afterRender) opts.afterRender(bodyEl);
    }

    // -------------------------------------------------------------------------
    // CRUD Modal Helper
    // -------------------------------------------------------------------------
    const crudModalEl = document.getElementById('winboxCrudModal');
    const crudModal = crudModalEl ? new bootstrap.Modal(crudModalEl) : null;
    const crudForm = document.getElementById('winboxCrudForm');
    const crudTitle = document.getElementById('winboxCrudTitle');
    const crudBody = document.getElementById('winboxCrudBody');
    let crudSubmitHandler = null;

    if (crudForm) {
        crudForm.addEventListener('submit', (e) => {
            e.preventDefault();
            if (crudSubmitHandler) {
                const formData = new FormData(crudForm);
                const ok = crudSubmitHandler(Object.fromEntries(formData.entries()));
                if (ok !== false) {
                    crudModal.hide();
                    refreshAllOpenWindows();
                }
            }
        });
    }

    function openCrudModal(title, fieldsHtml, onSubmit) {
        crudTitle.textContent = title;
        crudBody.innerHTML = fieldsHtml;
        crudSubmitHandler = onSubmit;
        crudModal.show();
    }

    function ifaceOptionsHtml(selectedVal) {
        return state.interfaces
            .map((i) => `<option value="${esc(i.name)}" ${i.name === selectedVal ? 'selected' : ''}>${esc(i.name)}</option>`)
            .join('');
    }

    function poolOptionsHtml(selectedVal) {
        const base = `<option value="static-only" ${selectedVal === 'static-only' ? 'selected' : ''}>static-only</option>`;
        return base + state.dhcpPools
            .map((p) => `<option value="${esc(p.name)}" ${p.name === selectedVal ? 'selected' : ''}>${esc(p.name)} (${esc(p.ranges)})</option>`)
            .join('');
    }

    // -------------------------------------------------------------------------
    // Window Content Renderers
    // -------------------------------------------------------------------------
    function renderWindowContent(key) {
        const win = openWindows.get(key);
        if (!win) return;
        const bodyEl = win.el.querySelector('.wb-win-body');

        if (key.startsWith('pc-win:')) {
            renderPcClient(bodyEl, key, key.slice(7));
            return;
        }
        if (key.startsWith('switch-win:')) {
            renderSwitchClient(bodyEl, key, key.slice(11));
            return;
        }
        if (key.startsWith('ap-win:')) {
            renderApClient(bodyEl, key, key.slice(7));
            return;
        }
        switch (key) {
            case 'topology':
                renderTopology(bodyEl, key);
                break;
            case 'pc-client-1':
                renderPcClient(bodyEl, key, Object.keys(state.topology.pcs)[0] || 'pc-1');
                break;
            case 'pc-client-2':
                renderPcClient(bodyEl, key, Object.keys(state.topology.pcs)[1] || 'pc-2');
                break;
            case 'lab-info':
                renderLabInfo(bodyEl);
                break;
            case 'interfaces':
                renderInterfaces(bodyEl, key);
                break;
            case 'ip-addresses':
                renderIpAddresses(bodyEl, key);
                break;
            case 'ip-pool':
                renderIpPool(bodyEl, key);
                break;
            case 'ip-dhcp-server':
                renderDhcpServer(bodyEl, key);
                break;
            case 'ip-routes':
                renderRoutes(bodyEl, key);
                break;
            case 'ip-firewall':
                renderFirewall(bodyEl, key);
                break;
            case 'queues':
                renderQueues(bodyEl, key);
                break;
            case 'system-identity':
                renderSystemIdentity(bodyEl);
                break;
            case 'terminal':
                renderTerminal(bodyEl);
                break;
            case 'tools-ping':
                renderPingTool(bodyEl);
                break;
        }
    }

    // 1. Lab Info & Topology
    function renderLabInfo(bodyEl) {
        const topo = parseJsonSafe(BOOT.lab?.topologi_json, { nodes: [], links: [] });
        const nodes = Array.isArray(topo.nodes) ? topo.nodes : [];
        const links = Array.isArray(topo.links) ? topo.links : [];

        bodyEl.innerHTML = `
            <div class="p-3">
                <h6 class="fw-bold text-primary mb-2"><i class="bi bi-journal-check me-1"></i>${esc(BOOT.lab?.judul)}</h6>
                <p class="small text-secondary mb-3">${esc(BOOT.lab?.deskripsi)}</p>

                <h6 class="fw-semibold small text-uppercase text-muted mb-2">Topologi Jaringan</h6>
                <div class="row g-2 mb-3">
                    ${nodes.length === 0
                        ? '<div class="col-12 small text-muted">Tidak ada node topologi terdefinisi.</div>'
                        : nodes.map((n) => `
                            <div class="col-md-4">
                                <div class="border rounded p-2 bg-light h-100 small">
                                    <div class="fw-bold text-dark"><i class="bi bi-hdd-network me-1 text-info"></i>${esc(n.label || n.id)}</div>
                                    ${Object.entries(n).filter(([k]) => k !== 'id' && k !== 'label').map(([k, v]) => `
                                        <div class="text-muted" style="font-size:0.75rem;"><code>${esc(k)}</code>: ${esc(v)}</div>
                                    `).join('')}
                                </div>
                            </div>
                        `).join('')}
                </div>

                ${links.length > 0 ? `
                    <h6 class="fw-semibold small text-uppercase text-muted mb-2">Koneksi Kabel / Interface</h6>
                    <ul class="list-group list-group-flush border rounded small">
                        ${links.map((l) => `
                            <li class="list-group-item py-1 d-flex justify-content-between">
                                <span><strong>${esc(l.from)}</strong> <i class="bi bi-arrow-left-right mx-1 text-info"></i> <strong>${esc(l.to)}</strong></span>
                                <span class="badge bg-secondary">${esc(l.interface || '-')}</span>
                            </li>
                        `).join('')}
                    </ul>
                ` : ''}

                ${BOOT.submission?.catatan_guru ? `
                    <div class="alert alert-info py-2 px-3 small mt-3 mb-0">
                        <strong>Catatan Guru:</strong> ${esc(BOOT.submission.catatan_guru)}
                    </div>
                ` : ''}
            </div>
        `;
    }

    // 2. Interfaces
    function renderInterfaces(bodyEl, key) {
        const showForm = (item = null) => {
            const isWan = !item || item.name.toLowerCase().startsWith('ether1');
            openCrudModal(item ? `Edit Interface: ${item.name}` : 'New Interface', `
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Name</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="${esc(item?.name || '')}" placeholder="ether1" required>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Type</label>
                        <select name="type" class="form-select form-select-sm">
                            ${['ether', 'bridge', 'wlan', 'vlan'].map((t) => `<option value="${t}" ${(item?.type || 'ether') === t ? 'selected' : ''}>${t}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">MTU</label>
                        <input type="number" name="mtu" class="form-control form-control-sm" value="${esc(item?.mtu || 1500)}" min="68" max="9000">
                    </div>
                </div>
                ${isWan ? `
                <div class="mb-2">
                    <label class="form-label small fw-semibold">WAN IP Mode (ether1)</label>
                    <select name="wan_mode" class="form-select form-select-sm">
                        <option value="static" ${(item?.wan_mode || 'static') === 'static' ? 'selected' : ''}>Static IP (Manual di IP -&gt; Addresses)</option>
                        <option value="dhcp-client" ${(item?.wan_mode || '') === 'dhcp-client' ? 'selected' : ''}>DHCP Client (Otomatis dari ISP)</option>
                    </select>
                </div>` : ''}
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Comment</label>
                    <input type="text" name="comment" class="form-control form-control-sm" value="${esc(item?.comment || '')}" placeholder="Keterangan interface">
                </div>
            `, (data) => {
                const name = data.name.trim();
                if (!name) return false;
                const wanMode = data.wan_mode || 'static';
                if (item) {
                    const oldName = item.name;
                    item.name = name;
                    item.type = data.type;
                    item.mtu = Number(data.mtu) || 1500;
                    item.wan_mode = wanMode;
                    item.comment = data.comment.trim();
                    state.ipAddresses.forEach((a) => { if (a.interface === oldName) a.interface = name; });
                    state.dhcpServers.forEach((d) => { if (d.interface === oldName) d.interface = name; });
                } else {
                    state.interfaces.push({
                        id: nextId(state.interfaces),
                        name,
                        type: data.type,
                        mtu: Number(data.mtu) || 1500,
                        wan_mode: wanMode,
                        comment: data.comment.trim(),
                        running: true,
                        disabled: false,
                    });
                }
                if (name.toLowerCase().startsWith('ether1') && wanMode === 'dhcp-client') {
                    const hasWanIp = state.ipAddresses.some((a) => a.interface === name);
                    if (!hasWanIp) {
                        state.ipAddresses.push({
                            id: nextId(state.ipAddresses),
                            address: '192.168.100.2/24',
                            network: '192.168.100.0',
                            interface: name,
                            comment: 'DHCP Client ISP',
                            disabled: false,
                        });
                    }
                    const hasDefRoute = state.routes.some((r) => r.dst_address === '0.0.0.0/0');
                    if (!hasDefRoute) {
                        state.routes.push({
                            id: nextId(state.routes),
                            dst_address: '0.0.0.0/0',
                            gateway: '192.168.100.1',
                            distance: 1,
                            routing_table: 'main',
                            comment: 'Default Route DHCP Client',
                            disabled: false,
                        });
                    }
                    showToast(`DHCP Client aktif pada ${name}: IP 192.168.100.2/24 & Gateway 192.168.100.1 ditambahkan.`);
                }
            });
        };

        renderTableModule(bodyEl, key, {
            items: state.interfaces,
            flagFn: (i) => (i.disabled ? 'X' : (i.running ? 'R' : '')),
            columns: [
                { label: 'Name', field: 'name', render: (i) => `<i class="bi bi-ethernet text-info me-1"></i><strong>${esc(i.name)}</strong>${i.name.toLowerCase().startsWith('ether1') ? ` <span class="badge bg-info text-dark" style="font-size:0.65rem;">${i.wan_mode === 'dhcp-client' ? 'DHCP Client' : 'Static'}</span>` : ''}` },
                { label: 'Type', field: 'type' },
                { label: 'MTU', field: 'mtu' },
                { label: 'Status', render: (i) => i.disabled ? '<span class="badge bg-secondary">Disabled</span>' : (i.running ? '<span class="badge bg-success">Running</span>' : '<span class="badge bg-light text-dark border">Idle</span>') },
                { label: 'Comment', field: 'comment' },
            ],
            onAdd: () => showForm(null),
            onEdit: (item) => showForm(item),
            onToggle: (item, disabled) => { item.disabled = disabled; if (!disabled) item.running = true; refreshAllOpenWindows(); },
            onDelete: (item) => {
                state.interfaces = state.interfaces.filter((x) => x.id !== item.id);
                refreshAllOpenWindows();
            },
        });
    }

    // 3. IP -> Addresses
    function renderIpAddresses(bodyEl, key) {
        const showForm = (item = null) => {
            openCrudModal(item ? 'Edit IP Address' : 'New IP Address', `
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Address (CIDR)</label>
                    <input type="text" name="address" id="modalIpCidr" class="form-control form-control-sm font-monospace" value="${esc(item?.address || '')}" placeholder="192.168.10.1/24" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Network (Otomatis)</label>
                    <input type="text" id="modalIpNetwork" class="form-control form-control-sm font-monospace bg-light" value="${esc(item?.network || '')}" placeholder="Terhitung otomatis dari CIDR" readonly>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Interface</label>
                    <select name="interface" class="form-select form-select-sm" required>${ifaceOptionsHtml(item?.interface)}</select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Comment</label>
                    <input type="text" name="comment" class="form-control form-control-sm" value="${esc(item?.comment || '')}" placeholder="IP LAN / WAN">
                </div>
            `, (data) => {
                const net = calcNetwork(data.address);
                if (!net) {
                    showToast('Format IP/CIDR tidak valid. Contoh: 192.168.10.1/24', 'error');
                    return false;
                }
                if (item) {
                    item.address = data.address.trim();
                    item.network = net;
                    item.interface = data.interface;
                    item.comment = data.comment.trim();
                } else {
                    state.ipAddresses.push({
                        id: nextId(state.ipAddresses),
                        address: data.address.trim(),
                        network: net,
                        interface: data.interface,
                        comment: data.comment.trim(),
                        disabled: false,
                    });
                }
            });
            document.getElementById('modalIpCidr')?.addEventListener('input', (e) => {
                const out = document.getElementById('modalIpNetwork');
                if (out) out.value = calcNetwork(e.target.value) || 'Format CIDR belum valid';
            });
        };

        renderTableModule(bodyEl, key, {
            items: state.ipAddresses,
            columns: [
                { label: 'Address', field: 'address', render: (a) => `<code>${esc(a.address)}</code>` },
                { label: 'Network', field: 'network', render: (a) => `<code>${esc(a.network)}</code>` },
                { label: 'Interface', field: 'interface' },
                { label: 'Comment', field: 'comment' },
            ],
            onAdd: () => showForm(null),
            onEdit: (item) => showForm(item),
            onToggle: (item, disabled) => { item.disabled = disabled; refreshAllOpenWindows(); },
            onDelete: (item) => {
                state.ipAddresses = state.ipAddresses.filter((x) => x.id !== item.id);
                refreshAllOpenWindows();
            },
        });
    }

    // 4. IP -> Pool
    function renderIpPool(bodyEl, key) {
        const showForm = (item = null) => {
            openCrudModal(item ? 'Edit IP Pool' : 'New IP Pool', `
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Name</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="${esc(item?.name || 'dhcp_pool1')}" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Addresses Range</label>
                    <input type="text" name="ranges" class="form-control form-control-sm" value="${esc(item?.ranges || '')}" placeholder="192.168.10.10-192.168.10.50" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Next Pool</label>
                    <input type="text" name="next_pool" class="form-control form-control-sm" value="${esc(item?.next_pool || 'none')}">
                </div>
            `, (data) => {
                if (!isValidIpRange(data.ranges)) {
                    showToast('Format range IP Pool tidak valid. Contoh: 192.168.10.10-192.168.10.50 (IP awal <= IP akhir).', 'error');
                    return false;
                }
                if (item) {
                    item.name = data.name.trim();
                    item.ranges = data.ranges.trim();
                    item.next_pool = data.next_pool.trim() || 'none';
                } else {
                    state.dhcpPools.push({
                        id: nextId(state.dhcpPools),
                        name: data.name.trim(),
                        ranges: data.ranges.trim(),
                        next_pool: data.next_pool.trim() || 'none',
                        disabled: false,
                    });
                }
            });
        };

        renderTableModule(bodyEl, key, {
            items: state.dhcpPools,
            columns: [
                { label: 'Name', field: 'name', render: (p) => `<strong>${esc(p.name)}</strong>` },
                { label: 'Addresses', field: 'ranges', render: (p) => `<code>${esc(p.ranges)}</code>` },
                { label: 'Next Pool', field: 'next_pool' },
            ],
            onAdd: () => showForm(null),
            onEdit: (item) => showForm(item),
            onToggle: (item, disabled) => { item.disabled = disabled; refreshAllOpenWindows(); },
            onDelete: (item) => {
                state.dhcpPools = state.dhcpPools.filter((x) => x.id !== item.id);
                refreshAllOpenWindows();
            },
        });
    }

    // 5. IP -> DHCP Server (DHCP, Setup, Networks, Leases)
    function renderDhcpServer(bodyEl, key) {
        const win = openWindows.get(key);
        const tab = win.subtab || 'dhcp';

        const subtabsHtml = `
            <div class="wb-subtabs">
                <button type="button" class="wb-subtab-btn ${tab === 'dhcp' ? 'active' : ''}" data-subtab="dhcp">DHCP</button>
                <button type="button" class="wb-subtab-btn ${tab === 'setup' ? 'active' : ''}" data-subtab="setup"><i class="bi bi-magic me-1"></i>DHCP Setup</button>
                <button type="button" class="wb-subtab-btn ${tab === 'networks' ? 'active' : ''}" data-subtab="networks">Networks</button>
                <button type="button" class="wb-subtab-btn ${tab === 'leases' ? 'active' : ''}" data-subtab="leases">Leases</button>
            </div>
        `;

        if (tab === 'setup') {
            bodyEl.innerHTML = `
                ${subtabsHtml}
                <div class="p-3 overflow-auto">
                    <h6 class="fw-bold text-primary mb-1"><i class="bi bi-magic me-1"></i>DHCP Setup Wizard</h6>
                    <p class="small text-muted mb-3">Otomatis membuat IP Pool, DHCP Network, dan DHCP Server pada interface terpilih.</p>
                    <form id="dhcpWizardForm" class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">DHCP Server Interface</label>
                            <select name="interface" id="wizIface" class="form-select form-select-sm" required>${ifaceOptionsHtml('')}</select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">DHCP Address Space (CIDR)</label>
                            <input type="text" name="network" id="wizNetwork" class="form-control form-control-sm" placeholder="192.168.10.0/24" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Gateway for DHCP Network</label>
                            <input type="text" name="gateway" id="wizGateway" class="form-control form-control-sm" placeholder="192.168.10.1" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Addresses to Give Out (Pool)</label>
                            <input type="text" name="ranges" id="wizRanges" class="form-control form-control-sm" placeholder="192.168.10.2-192.168.10.254" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">DNS Servers</label>
                            <input type="text" name="dns_server" class="form-control form-control-sm" value="8.8.8.8, 1.1.1.1" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Lease Time</label>
                            <input type="text" name="lease_time" class="form-control form-control-sm" value="10m" required>
                        </div>
                        <div class="col-12 mt-3">
                            <button type="submit" class="btn btn-sm btn-primary fw-semibold">
                                <i class="bi bi-check2-circle me-1"></i>Jalankan DHCP Setup
                            </button>
                        </div>
                    </form>
                </div>
            `;

            bodyEl.querySelectorAll('[data-subtab]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    win.subtab = btn.dataset.subtab;
                    renderWindowContent(key);
                });
            });

            const autofillFromIface = () => {
                const iface = bodyEl.querySelector('#wizIface').value;
                const foundIp = state.ipAddresses.find((a) => a.interface === iface && !a.disabled);
                if (foundIp) {
                    const [ip, prefix] = foundIp.address.split('/');
                    const net = calcNetwork(foundIp.address);
                    const octets = net.split('.');
                    bodyEl.querySelector('#wizNetwork').value = `${net}/${prefix}`;
                    bodyEl.querySelector('#wizGateway').value = ip;
                    bodyEl.querySelector('#wizRanges').value = `${octets[0]}.${octets[1]}.${octets[2]}.10-${octets[0]}.${octets[1]}.${octets[2]}.50`;
                }
            };
            bodyEl.querySelector('#wizIface')?.addEventListener('change', autofillFromIface);
            autofillFromIface();

            bodyEl.querySelector('#dhcpWizardForm')?.addEventListener('submit', (e) => {
                e.preventDefault();
                const fd = Object.fromEntries(new FormData(e.target).entries());
                const poolName = `dhcp_pool_${fd.interface}`;
                const serverName = `dhcp_${fd.interface}`;

                state.dhcpPools.push({
                    id: nextId(state.dhcpPools),
                    name: poolName,
                    ranges: fd.ranges.trim(),
                    next_pool: 'none',
                    disabled: false,
                });
                state.dhcpNetworks.push({
                    id: nextId(state.dhcpNetworks),
                    address: fd.network.trim(),
                    gateway: fd.gateway.trim(),
                    dns_server: fd.dns_server.trim(),
                    comment: `Setup ${fd.interface}`,
                    disabled: false,
                });
                state.dhcpServers.push({
                    id: nextId(state.dhcpServers),
                    name: serverName,
                    interface: fd.interface,
                    lease_time: fd.lease_time.trim() || '10m',
                    address_pool: poolName,
                    disabled: false,
                });

                showToast(`DHCP Setup pada ${fd.interface} berhasil dibuat!`);
                win.subtab = 'dhcp';
                refreshAllOpenWindows();
            });
            return;
        }

        if (tab === 'networks') {
            const showNetForm = (item = null) => {
                openCrudModal(item ? 'Edit DHCP Network' : 'New DHCP Network', `
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Address (CIDR)</label>
                        <input type="text" name="address" class="form-control form-control-sm" value="${esc(item?.address || '')}" placeholder="192.168.10.0/24" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Gateway</label>
                        <input type="text" name="gateway" class="form-control form-control-sm" value="${esc(item?.gateway || '')}" placeholder="192.168.10.1" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">DNS Servers</label>
                        <input type="text" name="dns_server" class="form-control form-control-sm" value="${esc(item?.dns_server || '8.8.8.8')}">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Comment</label>
                        <input type="text" name="comment" class="form-control form-control-sm" value="${esc(item?.comment || '')}">
                    </div>
                `, (data) => {
                    if (item) {
                        Object.assign(item, { address: data.address.trim(), gateway: data.gateway.trim(), dns_server: data.dns_server.trim(), comment: data.comment.trim() });
                    } else {
                        state.dhcpNetworks.push({ id: nextId(state.dhcpNetworks), address: data.address.trim(), gateway: data.gateway.trim(), dns_server: data.dns_server.trim(), comment: data.comment.trim(), disabled: false });
                    }
                });
            };
            renderTableModule(bodyEl, key, {
                subtabsHtml,
                items: state.dhcpNetworks,
                columns: [
                    { label: 'Address', render: (n) => `<code>${esc(n.address)}</code>` },
                    { label: 'Gateway', render: (n) => `<code>${esc(n.gateway)}</code>` },
                    { label: 'DNS Servers', field: 'dns_server' },
                    { label: 'Comment', field: 'comment' },
                ],
                onAdd: () => showNetForm(null),
                onEdit: (item) => showNetForm(item),
                onToggle: (item, disabled) => { item.disabled = disabled; refreshAllOpenWindows(); },
                onDelete: (item) => { state.dhcpNetworks = state.dhcpNetworks.filter((x) => x.id !== item.id); refreshAllOpenWindows(); },
            });
            return;
        }

        if (tab === 'leases') {
            const showLeaseForm = (item = null) => {
                openCrudModal(item ? 'Edit DHCP Lease' : 'New Static DHCP Lease', `
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">IP Address</label>
                        <input type="text" name="address" class="form-control form-control-sm" value="${esc(item?.address || '')}" placeholder="192.168.10.20" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">MAC Address</label>
                        <input type="text" name="mac_address" class="form-control form-control-sm" value="${esc(item?.mac_address || '08:00:27:11:22:33')}" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Host Name</label>
                        <input type="text" name="host_name" class="form-control form-control-sm" value="${esc(item?.host_name || 'PC-Lab-01')}">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">DHCP Server</label>
                        <input type="text" name="server" class="form-control form-control-sm" value="${esc(item?.server || state.dhcpServers[0]?.name || 'dhcp1')}">
                    </div>
                `, (data) => {
                    if (item) {
                        Object.assign(item, { address: data.address.trim(), mac_address: data.mac_address.trim(), host_name: data.host_name.trim(), server: data.server.trim() });
                    } else {
                        state.dhcpLeases.push({ id: nextId(state.dhcpLeases), address: data.address.trim(), mac_address: data.mac_address.trim(), host_name: data.host_name.trim(), server: data.server.trim(), status: 'bound', disabled: false });
                    }
                });
            };
            renderTableModule(bodyEl, key, {
                subtabsHtml,
                items: state.dhcpLeases,
                columns: [
                    { label: 'Address', render: (l) => `<code>${esc(l.address)}</code>` },
                    { label: 'MAC Address', render: (l) => `<code>${esc(l.mac_address)}</code>` },
                    { label: 'Host Name', field: 'host_name' },
                    { label: 'Server', field: 'server' },
                    { label: 'Status', render: (l) => `<span class="badge bg-success">${esc(l.status)}</span>` },
                ],
                onAdd: () => showLeaseForm(null),
                onEdit: (item) => showLeaseForm(item),
                onToggle: (item, disabled) => { item.disabled = disabled; refreshAllOpenWindows(); },
                onDelete: (item) => { state.dhcpLeases = state.dhcpLeases.filter((x) => x.id !== item.id); refreshAllOpenWindows(); },
            });
            return;
        }

        // Default tab: DHCP Server list
        const showSrvForm = (item = null) => {
            openCrudModal(item ? 'Edit DHCP Server' : 'New DHCP Server', `
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Name</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="${esc(item?.name || 'dhcp1')}" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Interface</label>
                    <select name="interface" class="form-select form-select-sm">${ifaceOptionsHtml(item?.interface)}</select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Lease Time</label>
                        <input type="text" name="lease_time" class="form-control form-control-sm" value="${esc(item?.lease_time || '10m')}">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Address Pool</label>
                        <select name="address_pool" class="form-select form-select-sm">${poolOptionsHtml(item?.address_pool)}</select>
                    </div>
                </div>
            `, (data) => {
                if (data.address_pool !== 'static-only' && !state.dhcpPools.some((p) => p.name === data.address_pool)) {
                    showToast('Pilih Address Pool yang sudah dibuat di IP -> Pool terlebih dahulu.', 'error');
                    return false;
                }
                if (item) {
                    Object.assign(item, { name: data.name.trim(), interface: data.interface, lease_time: data.lease_time.trim(), address_pool: data.address_pool });
                } else {
                    state.dhcpServers.push({ id: nextId(state.dhcpServers), name: data.name.trim(), interface: data.interface, lease_time: data.lease_time.trim(), address_pool: data.address_pool, disabled: false });
                }
            });
        };

        renderTableModule(bodyEl, key, {
            subtabsHtml,
            items: state.dhcpServers,
            columns: [
                { label: 'Name', render: (s) => `<strong>${esc(s.name)}</strong>` },
                { label: 'Interface', field: 'interface' },
                { label: 'Lease Time', field: 'lease_time' },
                { label: 'Address Pool', field: 'address_pool' },
            ],
            onAdd: () => showSrvForm(null),
            onEdit: (item) => showSrvForm(item),
            onToggle: (item, disabled) => { item.disabled = disabled; refreshAllOpenWindows(); },
            onDelete: (item) => { state.dhcpServers = state.dhcpServers.filter((x) => x.id !== item.id); refreshAllOpenWindows(); },
        });
    }

    // 6. IP -> Routes (includes DAC dynamic connected routes)
    function renderRoutes(bodyEl, key) {
        const dynamicRoutes = state.ipAddresses
            .filter((a) => !a.disabled && a.network)
            .map((a, idx) => ({
                id: `dac-${idx}`,
                _dynamic: true,
                dst_address: `${a.network}/${a.address.split('/')[1] || '24'}`,
                gateway: `${a.interface} reachable`,
                distance: 0,
                routing_table: 'main',
                comment: 'Dynamic Connected',
                disabled: false,
            }));

        const allRoutes = [...state.routes, ...dynamicRoutes];

        const showForm = (item = null) => {
            openCrudModal(item ? 'Edit Route' : 'New Route', `
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Dst. Address</label>
                    <input type="text" name="dst_address" class="form-control form-control-sm" value="${esc(item?.dst_address || '0.0.0.0/0')}" placeholder="0.0.0.0/0" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Gateway</label>
                    <input type="text" name="gateway" class="form-control form-control-sm" value="${esc(item?.gateway || '')}" placeholder="192.168.100.1" required>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Distance</label>
                        <input type="number" name="distance" class="form-control form-control-sm" value="${esc(item?.distance || 1)}" min="1" max="255">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Routing Table</label>
                        <input type="text" name="routing_table" class="form-control form-control-sm" value="${esc(item?.routing_table || 'main')}">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Comment</label>
                    <input type="text" name="comment" class="form-control form-control-sm" value="${esc(item?.comment || '')}">
                </div>
            `, (data) => {
                if (item) {
                    Object.assign(item, { dst_address: data.dst_address.trim(), gateway: data.gateway.trim(), distance: Number(data.distance) || 1, routing_table: data.routing_table.trim() || 'main', comment: data.comment.trim() });
                } else {
                    state.routes.push({ id: nextId(state.routes), dst_address: data.dst_address.trim(), gateway: data.gateway.trim(), distance: Number(data.distance) || 1, routing_table: data.routing_table.trim() || 'main', comment: data.comment.trim(), disabled: false });
                }
            });
        };

        renderTableModule(bodyEl, key, {
            items: allRoutes,
            flagFn: (r) => r._dynamic ? 'DAC' : (r.disabled ? 'XS' : 'AS'),
            columns: [
                { label: 'Dst. Address', render: (r) => `<code>${esc(r.dst_address)}</code>` },
                { label: 'Gateway', render: (r) => `<code>${esc(r.gateway)}</code>` },
                { label: 'Distance', field: 'distance' },
                { label: 'Table', field: 'routing_table' },
                { label: 'Comment', field: 'comment' },
            ],
            onAdd: () => showForm(null),
            onEdit: (item) => showForm(item),
            onToggle: (item, disabled) => { item.disabled = disabled; refreshAllOpenWindows(); },
            onDelete: (item) => { state.routes = state.routes.filter((x) => x.id !== item.id); refreshAllOpenWindows(); },
            footerNote: 'DAC = Dynamic Active Connected (otomatis dari IP Address), AS = Active Static.',
        });
    }

    // 7. IP -> Firewall (NAT & Filter Rules)
    function renderFirewall(bodyEl, key) {
        const win = openWindows.get(key);
        const tab = win.subtab || 'nat';

        const subtabsHtml = `
            <div class="wb-subtabs">
                <button type="button" class="wb-subtab-btn ${tab === 'nat' ? 'active' : ''}" data-subtab="nat">NAT</button>
                <button type="button" class="wb-subtab-btn ${tab === 'filter' ? 'active' : ''}" data-subtab="filter">Filter Rules</button>
            </div>
        `;

        if (tab === 'filter') {
            const showFilterForm = (item = null) => {
                openCrudModal(item ? 'Edit Filter Rule' : 'New Firewall Filter Rule', `
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Chain</label>
                            <select name="chain" class="form-select form-select-sm">
                                ${['input', 'forward', 'output'].map((c) => `<option value="${c}" ${(item?.chain || 'forward') === c ? 'selected' : ''}>${c}</option>`).join('')}
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Action</label>
                            <select name="action" class="form-select form-select-sm">
                                ${['accept', 'drop', 'reject', 'log'].map((a) => `<option value="${a}" ${(item?.action || 'accept') === a ? 'selected' : ''}>${a}</option>`).join('')}
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Src. Address</label>
                            <input type="text" name="src_address" class="form-control form-control-sm" value="${esc(item?.src_address || '')}" placeholder="Opsional">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Dst. Address</label>
                            <input type="text" name="dst_address" class="form-control form-control-sm" value="${esc(item?.dst_address || '')}" placeholder="Opsional">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Protocol</label>
                            <select name="protocol" class="form-select form-select-sm">
                                ${['', 'tcp', 'udp', 'icmp'].map((p) => `<option value="${p}" ${(item?.protocol || '') === p ? 'selected' : ''}>${p || '(any)'}</option>`).join('')}
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Dst. Port</label>
                            <input type="text" name="dst_port" class="form-control form-control-sm" value="${esc(item?.dst_port || '')}" placeholder="80,443">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Comment</label>
                        <input type="text" name="comment" class="form-control form-control-sm" value="${esc(item?.comment || '')}">
                    </div>
                `, (data) => {
                    if (item) {
                        Object.assign(item, { chain: data.chain, action: data.action, src_address: data.src_address.trim(), dst_address: data.dst_address.trim(), protocol: data.protocol, dst_port: data.dst_port.trim(), comment: data.comment.trim() });
                    } else {
                        state.firewallFilter.push({ id: nextId(state.firewallFilter), chain: data.chain, action: data.action, src_address: data.src_address.trim(), dst_address: data.dst_address.trim(), protocol: data.protocol, dst_port: data.dst_port.trim(), comment: data.comment.trim(), disabled: false });
                    }
                });
            };

            renderTableModule(bodyEl, key, {
                subtabsHtml,
                items: state.firewallFilter,
                columns: [
                    { label: 'Chain', field: 'chain' },
                    { label: 'Action', render: (f) => `<span class="badge ${f.action === 'drop' || f.action === 'reject' ? 'bg-danger' : 'bg-success'}">${esc(f.action)}</span>` },
                    { label: 'Src. Address', field: 'src_address' },
                    { label: 'Dst. Address', field: 'dst_address' },
                    { label: 'Proto / Port', render: (f) => `${esc(f.protocol || 'any')}${f.dst_port ? ':' + esc(f.dst_port) : ''}` },
                    { label: 'Comment', field: 'comment' },
                ],
                onAdd: () => showFilterForm(null),
                onEdit: (item) => showFilterForm(item),
                onToggle: (item, disabled) => { item.disabled = disabled; refreshAllOpenWindows(); },
                onDelete: (item) => { state.firewallFilter = state.firewallFilter.filter((x) => x.id !== item.id); refreshAllOpenWindows(); },
            });
            return;
        }

        // NAT Tab
        const showNatForm = (item = null) => {
            openCrudModal(item ? 'Edit NAT Rule' : 'New NAT Rule', `
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Chain</label>
                        <select name="chain" class="form-select form-select-sm">
                            ${['srcnat', 'dstnat'].map((c) => `<option value="${c}" ${(item?.chain || 'srcnat') === c ? 'selected' : ''}>${c}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Action</label>
                        <select name="action" class="form-select form-select-sm">
                            ${['masquerade', 'src-nat', 'dst-nat', 'redirect'].map((a) => `<option value="${a}" ${(item?.action || 'masquerade') === a ? 'selected' : ''}>${a}</option>`).join('')}
                        </select>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Out. Interface</label>
                        <select name="out_interface" class="form-select form-select-sm">
                            <option value="">(any)</option>
                            ${ifaceOptionsHtml(item?.out_interface)}
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Src. Address</label>
                        <input type="text" name="src_address" class="form-control form-control-sm" value="${esc(item?.src_address || '')}" placeholder="Opsional">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">To Addresses (untuk dst-nat / src-nat)</label>
                    <input type="text" name="to_addresses" class="form-control form-control-sm" value="${esc(item?.to_addresses || '')}" placeholder="Opsional">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Comment</label>
                    <input type="text" name="comment" class="form-control form-control-sm" value="${esc(item?.comment || '')}" placeholder="NAT Masquerade Internet">
                </div>
            `, (data) => {
                if (item) {
                    Object.assign(item, { chain: data.chain, action: data.action, out_interface: data.out_interface, src_address: data.src_address.trim(), to_addresses: data.to_addresses.trim(), comment: data.comment.trim() });
                } else {
                    state.firewallNat.push({ id: nextId(state.firewallNat), chain: data.chain, action: data.action, out_interface: data.out_interface, src_address: data.src_address.trim(), to_addresses: data.to_addresses.trim(), comment: data.comment.trim(), disabled: false });
                }
            });
        };

        renderTableModule(bodyEl, key, {
            subtabsHtml,
            items: state.firewallNat,
            columns: [
                { label: 'Chain', field: 'chain' },
                { label: 'Action', render: (f) => `<span class="badge bg-info text-dark">${esc(f.action)}</span>` },
                { label: 'Out. Interface', field: 'out_interface' },
                { label: 'Src. Address', field: 'src_address' },
                { label: 'To Addresses', field: 'to_addresses' },
                { label: 'Comment', field: 'comment' },
            ],
            onAdd: () => showNatForm(null),
            onEdit: (item) => showNatForm(item),
            onToggle: (item, disabled) => { item.disabled = disabled; refreshAllOpenWindows(); },
            onDelete: (item) => { state.firewallNat = state.firewallNat.filter((x) => x.id !== item.id); refreshAllOpenWindows(); },
        });
    }

    // 8. Queues (Simple Queues)
    function renderQueues(bodyEl, key) {
        const showForm = (item = null) => {
            openCrudModal(item ? 'Edit Simple Queue' : 'New Simple Queue', `
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Name</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="${esc(item?.name || 'Limit-LAN')}" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Target (IP / Subnet / Interface)</label>
                    <input type="text" name="target" class="form-control form-control-sm" value="${esc(item?.target || '')}" placeholder="192.168.10.0/24 atau ether2" required>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Max Limit (Upload/Download)</label>
                        <input type="text" name="max_limit" class="form-control form-control-sm" value="${esc(item?.max_limit || '10M/10M')}" placeholder="10M/10M" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Priority</label>
                        <input type="text" name="priority" class="form-control form-control-sm" value="${esc(item?.priority || '8/8')}">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Comment</label>
                    <input type="text" name="comment" class="form-control form-control-sm" value="${esc(item?.comment || '')}">
                </div>
            `, (data) => {
                if (!isValidQueueTarget(data.target)) {
                    showToast('Target Queue harus berupa IPv4, CIDR (192.168.10.0/24), atau nama Interface yang valid.', 'error');
                    return false;
                }
                if (!isValidMaxLimit(data.max_limit)) {
                    showToast('Format Max-Limit tidak valid. Gunakan format upload/download seperti 10M/10M atau 512k/2M.', 'error');
                    return false;
                }
                if (item) {
                    Object.assign(item, { name: data.name.trim(), target: data.target.trim(), max_limit: data.max_limit.trim(), priority: data.priority.trim(), comment: data.comment.trim() });
                } else {
                    state.queues.push({ id: nextId(state.queues), name: data.name.trim(), target: data.target.trim(), max_limit: data.max_limit.trim(), priority: data.priority.trim(), comment: data.comment.trim(), disabled: false });
                }
            });
        };

        renderTableModule(bodyEl, key, {
            items: state.queues,
            columns: [
                { label: 'Name', render: (q) => `<strong>${esc(q.name)}</strong>` },
                { label: 'Target', render: (q) => `<code>${esc(q.target)}</code>` },
                { label: 'Max Limit (Up/Down)', render: (q) => `<span class="badge bg-primary">${esc(q.max_limit)}</span>` },
                { label: 'Priority', field: 'priority' },
                { label: 'Comment', field: 'comment' },
            ],
            onAdd: () => showForm(null),
            onEdit: (item) => showForm(item),
            onToggle: (item, disabled) => { item.disabled = disabled; refreshAllOpenWindows(); },
            onDelete: (item) => { state.queues = state.queues.filter((x) => x.id !== item.id); refreshAllOpenWindows(); },
        });
    }

    // 9. System -> Identity
    function renderSystemIdentity(bodyEl) {
        bodyEl.innerHTML = `
            <div class="p-3">
                <form id="identityForm">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Identity Name</label>
                        <input type="text" id="identityInput" class="form-control form-control-sm" value="${esc(state.identity)}" maxlength="100" required>
                        <div class="form-text">Nama identitas router yang tampil pada header Winbox dan prompt CLI.</div>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold">
                            <i class="bi bi-check-lg me-1"></i>Apply Identity
                        </button>
                    </div>
                </form>
            </div>
        `;
        bodyEl.querySelector('#identityForm')?.addEventListener('submit', (e) => {
            e.preventDefault();
            const val = bodyEl.querySelector('#identityInput').value.trim();
            if (!val) return;
            state.identity = val;
            refreshAllOpenWindows();
            showToast(`Identity router diubah menjadi "${val}"`);
        });
    }

    // 10. New Terminal (RouterOS CLI) - Tersinkronisasi langsung dengan GUI & DB
    const cliHistory = [];
    let cliHistoryIdx = -1;

    function parseCliArgs(argString) {
        const args = {};
        const regex = /([a-zA-Z0-9_-]+)=("([^"]*)"|'([^']*)'|([^\s]+))/g;
        let m;
        while ((m = regex.exec(argString)) !== null) {
            const key = m[1].toLowerCase();
            const val = m[3] ?? m[4] ?? m[5] ?? '';
            args[key] = val;
        }
        return args;
    }

    function generateRscExport() {
        const nowStr = new Date().toISOString().replace('T', ' ').slice(0, 19);
        const lines = [
            `# ${nowStr} by Virtual MikroTik RouterOS (AIJ SMKN 1 Kemlagi)`,
            `# software id = VMT-SMKN1KEMLAGI`,
            `/system identity`,
            `set name="${state.identity}"`,
        ];

        if (state.interfaces.length > 0) {
            lines.push('/interface ethernet');
            state.interfaces.forEach((i) => {
                lines.push(`set [ find default-name=${i.name} ] name=${i.name} mtu=${i.mtu}${i.disabled ? ' disabled=yes' : ''}${i.comment ? ` comment="${i.comment}"` : ''}`);
            });
        }
        if (state.dhcpPools.length > 0) {
            lines.push('/ip pool');
            state.dhcpPools.forEach((p) => {
                lines.push(`add name=${p.name} ranges=${p.ranges}${p.next_pool && p.next_pool !== 'none' ? ` next-pool=${p.next_pool}` : ''}`);
            });
        }
        if (state.dhcpServers.length > 0) {
            lines.push('/ip dhcp-server');
            state.dhcpServers.forEach((s) => {
                lines.push(`add address-pool=${s.address_pool} interface=${s.interface} lease-time=${s.lease_time} name=${s.name}${s.disabled ? ' disabled=yes' : ''}`);
            });
        }
        if (state.ipAddresses.length > 0) {
            lines.push('/ip address');
            state.ipAddresses.forEach((a) => {
                lines.push(`add address=${a.address} interface=${a.interface} network=${a.network}${a.disabled ? ' disabled=yes' : ''}${a.comment ? ` comment="${a.comment}"` : ''}`);
            });
        }
        if (state.dhcpNetworks.length > 0) {
            lines.push('/ip dhcp-server network');
            state.dhcpNetworks.forEach((n) => {
                lines.push(`add address=${n.address} dns-server=${n.dns_server || '8.8.8.8'} gateway=${n.gateway}${n.comment ? ` comment="${n.comment}"` : ''}`);
            });
        }
        if (state.firewallNat.length > 0) {
            lines.push('/ip firewall nat');
            state.firewallNat.forEach((f) => {
                lines.push(`add action=${f.action} chain=${f.chain}${f.out_interface ? ` out-interface=${f.out_interface}` : ''}${f.src_address ? ` src-address=${f.src_address}` : ''}${f.to_addresses ? ` to-addresses=${f.to_addresses}` : ''}${f.disabled ? ' disabled=yes' : ''}${f.comment ? ` comment="${f.comment}"` : ''}`);
            });
        }
        if (state.firewallFilter.length > 0) {
            lines.push('/ip firewall filter');
            state.firewallFilter.forEach((f) => {
                lines.push(`add action=${f.action} chain=${f.chain}${f.protocol ? ` protocol=${f.protocol}` : ''}${f.dst_port ? ` dst-port=${f.dst_port}` : ''}${f.disabled ? ' disabled=yes' : ''}`);
            });
        }
        if (state.routes.length > 0) {
            lines.push('/ip route');
            state.routes.forEach((r) => {
                lines.push(`add distance=${r.distance} dst-address=${r.dst_address} gateway=${r.gateway}${r.disabled ? ' disabled=yes' : ''}${r.comment ? ` comment="${r.comment}"` : ''}`);
            });
        }
        if (state.queues.length > 0) {
            lines.push('/queue simple');
            state.queues.forEach((q) => {
                lines.push(`add max-limit=${q.max_limit} name="${q.name}" target=${q.target}${q.disabled ? ' disabled=yes' : ''}`);
            });
        }
        return lines.join('\n');
    }

    async function autoSaveAfterCli() {
        try {
            const saveUrl = BOOT.urls.apiSave || BOOT.urls.saveAjax;
            const data = await postAjax(saveUrl, serializeStateForServer());
            updateHeaderStatus(data.submission_status, data.updated_at);
            markClean();
            return { ok: true, message: 'Tersimpan ke database' };
        } catch (err) {
            showToast('Auto-save CLI gagal: ' + err.message, 'error');
            return { ok: false, message: err.message };
        }
    }

    function runCliCommand(rawCmd) {
        const trimmed = rawCmd.trim();
        if (!trimmed) return { text: '', mutated: false };
        // Mendukung perintah dengan '/' di depan maupun tanpa '/'
        const cmd = trimmed.replace(/^\/+/, '');
        const lower = cmd.toLowerCase();

        if (lower === 'help' || lower === '?') {
            return {
                mutated: false,
                text: [
                    'Perintah RouterOS CLI yang didukung:',
                    '  /system identity print',
                    '  /system identity set name="NAMA"',
                    '  /interface print',
                    '  /ip address print',
                    '  /ip address add address=192.168.10.1/24 interface=ether2',
                    '  /ip pool print',
                    '  /ip pool add name=dhcp_pool1 ranges=192.168.10.10-192.168.10.50',
                    '  /ip dhcp-server print',
                    '  /ip route print',
                    '  /ip route add dst-address=0.0.0.0/0 gateway=192.168.100.1',
                    '  /ip firewall nat print',
                    '  /ip firewall nat add chain=srcnat out-interface=ether1 action=masquerade',
                    '  /queue simple print',
                    '  /queue simple add name=Limit-LAN target=192.168.10.0/24 max-limit=10M/10M',
                    '  ping 8.8.8.8',
                    '  export',
                    '  clear',
                ].join('\n'),
            };
        }

        if (lower === 'system identity print') {
            return { mutated: false, text: `  name: ${state.identity}` };
        }

        const idMatch = cmd.match(/^system\s+identity\s+set\s+(.+)$/i);
        if (idMatch) {
            const args = parseCliArgs(idMatch[1]);
            const newName = (args.name || '').trim();
            if (!newName) return { mutated: false, text: 'failure: sintaks benar -> /system identity set name="NAMA"' };
            state.identity = newName;
            refreshAllOpenWindows();
            return { mutated: true, text: `Identity diubah menjadi: ${state.identity}` };
        }

        if (lower === 'interface print') {
            const lines = ['Flags: R - RUNNING; X - DISABLED', ' #   NAME          TYPE    MTU   COMMENT'];
            state.interfaces.forEach((i, idx) => {
                const fl = i.disabled ? 'X' : (i.running ? 'R' : ' ');
                lines.push(` ${idx} ${fl} ${i.name.padEnd(13)} ${i.type.padEnd(7)} ${String(i.mtu).padEnd(5)} ${i.comment}`);
            });
            return { mutated: false, text: lines.join('\n') };
        }

        if (lower === 'ip address print') {
            const lines = ['Flags: X - DISABLED', ' #   ADDRESS             NETWORK          INTERFACE'];
            state.ipAddresses.forEach((a, idx) => {
                lines.push(` ${idx} ${a.disabled ? 'X' : ' '} ${a.address.padEnd(19)} ${a.network.padEnd(16)} ${a.interface}`);
            });
            return { mutated: false, text: lines.join('\n') };
        }

        const ipAddMatch = cmd.match(/^ip\s+address\s+add\s+(.+)$/i);
        if (ipAddMatch) {
            const args = parseCliArgs(ipAddMatch[1]);
            const addr = (args.address || '').trim();
            const iface = (args.interface || '').trim();
            const net = calcNetwork(addr);
            if (!net) return { mutated: false, text: 'failure: format CIDR tidak valid (contoh: address=192.168.10.1/24)' };
            if (!state.interfaces.some((i) => i.name === iface)) {
                return { mutated: false, text: `failure: interface "${iface}" tidak ditemukan` };
            }
            state.ipAddresses.push({
                id: nextId(state.ipAddresses),
                address: addr,
                network: net,
                interface: iface,
                comment: args.comment || 'via CLI',
                disabled: false,
            });
            refreshAllOpenWindows();
            return { mutated: true, text: `IP Address ${addr} (network ${net}) ditambahkan pada ${iface}` };
        }

        if (lower === 'ip pool print') {
            const lines = [' #   NAME              RANGES'];
            state.dhcpPools.forEach((p, idx) => lines.push(` ${idx}   ${p.name.padEnd(17)} ${p.ranges}`));
            return { mutated: false, text: lines.join('\n') };
        }

        const poolAddMatch = cmd.match(/^ip\s+pool\s+add\s+(.+)$/i);
        if (poolAddMatch) {
            const args = parseCliArgs(poolAddMatch[1]);
            const name = (args.name || '').trim();
            const ranges = (args.ranges || '').trim();
            if (!name) return { mutated: false, text: 'failure: parameter name= wajib diisi' };
            if (!isValidIpRange(ranges)) return { mutated: false, text: 'failure: format ranges tidak valid (contoh: ranges=192.168.10.10-192.168.10.50)' };
            state.dhcpPools.push({
                id: nextId(state.dhcpPools),
                name,
                ranges,
                next_pool: args['next-pool'] || 'none',
                disabled: false,
            });
            refreshAllOpenWindows();
            return { mutated: true, text: `IP Pool "${name}" (${ranges}) berhasil ditambahkan` };
        }

        if (lower === 'ip dhcp-server print') {
            const lines = [' #   NAME              INTERFACE      ADDRESS-POOL      LEASE-TIME'];
            state.dhcpServers.forEach((s, idx) => lines.push(` ${idx}   ${s.name.padEnd(17)} ${s.interface.padEnd(14)} ${s.address_pool.padEnd(17)} ${s.lease_time}`));
            return { mutated: false, text: lines.join('\n') };
        }

        if (lower === 'ip route print') {
            const lines = ['Flags: AS - ACTIVE STATIC', ' #    DST-ADDRESS         GATEWAY            DISTANCE'];
            state.routes.forEach((r, idx) => lines.push(` ${idx} ${r.disabled ? 'XS' : 'AS'} ${r.dst_address.padEnd(19)} ${r.gateway.padEnd(18)} ${r.distance}`));
            return { mutated: false, text: lines.join('\n') };
        }

        const routeAddMatch = cmd.match(/^ip\s+route\s+add\s+(.+)$/i);
        if (routeAddMatch) {
            const args = parseCliArgs(routeAddMatch[1]);
            const dst = (args['dst-address'] || '0.0.0.0/0').trim();
            const gw = (args.gateway || '').trim();
            if (!calcNetwork(dst)) return { mutated: false, text: 'failure: dst-address harus format CIDR (contoh: 0.0.0.0/0)' };
            if (ipToInt(gw) === null && !state.interfaces.some((i) => i.name === gw)) {
                return { mutated: false, text: 'failure: gateway harus berupa IPv4 valid atau nama interface' };
            }
            state.routes.push({
                id: nextId(state.routes),
                dst_address: dst,
                gateway: gw,
                distance: Number(args.distance) || 1,
                routing_table: 'main',
                comment: args.comment || 'via CLI',
                disabled: false,
            });
            refreshAllOpenWindows();
            return { mutated: true, text: `Route dst-address=${dst} gateway=${gw} berhasil ditambahkan` };
        }

        if (lower === 'ip firewall nat print') {
            const lines = [' #   CHAIN    ACTION       OUT-INTERFACE   COMMENT'];
            state.firewallNat.forEach((f, idx) => lines.push(` ${idx} ${f.disabled ? 'X' : ' '} ${f.chain.padEnd(8)} ${f.action.padEnd(12)} ${(f.out_interface || '').padEnd(15)} ${f.comment}`));
            return { mutated: false, text: lines.join('\n') };
        }

        const natAddMatch = cmd.match(/^ip\s+firewall\s+nat\s+add\s+(.+)$/i);
        if (natAddMatch) {
            const args = parseCliArgs(natAddMatch[1]);
            const chain = (args.chain || 'srcnat').toLowerCase();
            const action = (args.action || 'masquerade').toLowerCase();
            const outIf = (args['out-interface'] || '').trim();
            if (!['srcnat', 'dstnat'].includes(chain)) return { mutated: false, text: 'failure: chain harus srcnat atau dstnat' };
            if (!['masquerade', 'src-nat', 'dst-nat', 'redirect'].includes(action)) return { mutated: false, text: 'failure: action NAT tidak valid' };
            if (outIf && !state.interfaces.some((i) => i.name === outIf)) {
                return { mutated: false, text: `failure: out-interface "${outIf}" tidak ditemukan` };
            }
            state.firewallNat.push({
                id: nextId(state.firewallNat),
                chain,
                src_address: args['src-address'] || '',
                out_interface: outIf,
                action,
                to_addresses: args['to-addresses'] || '',
                comment: args.comment || 'via CLI',
                disabled: false,
            });
            refreshAllOpenWindows();
            return { mutated: true, text: `Firewall NAT rule (${chain} -> ${action}${outIf ? ' out-interface=' + outIf : ''}) berhasil ditambahkan` };
        }

        if (lower === 'ip firewall filter print') {
            const lines = [' #   CHAIN     ACTION   PROTO   DST-PORT   COMMENT'];
            state.firewallFilter.forEach((f, idx) => lines.push(` ${idx} ${f.disabled ? 'X' : ' '} ${f.chain.padEnd(9)} ${f.action.padEnd(8)} ${(f.protocol || 'any').padEnd(7)} ${(f.dst_port || '').padEnd(10)} ${f.comment}`));
            return { mutated: false, text: lines.join('\n') };
        }

        if (lower === 'queue simple print') {
            const lines = [' #   NAME              TARGET              MAX-LIMIT'];
            state.queues.forEach((q, idx) => lines.push(` ${idx} ${q.disabled ? 'X' : ' '} ${q.name.padEnd(17)} ${q.target.padEnd(19)} ${q.max_limit}`));
            return { mutated: false, text: lines.join('\n') };
        }

        const qAddMatch = cmd.match(/^queue\s+simple\s+add\s+(.+)$/i);
        if (qAddMatch) {
            const args = parseCliArgs(qAddMatch[1]);
            const name = (args.name || '').trim();
            const target = (args.target || '').trim();
            const maxLimit = (args['max-limit'] || '').trim();
            if (!name || !isValidQueueTarget(target) || !isValidMaxLimit(maxLimit)) {
                return { mutated: false, text: 'failure: sintaks -> /queue simple add name=Limit target=192.168.10.0/24 max-limit=10M/10M' };
            }
            state.queues.push({
                id: nextId(state.queues),
                name,
                target,
                max_limit: maxLimit,
                priority: '8/8',
                comment: args.comment || 'via CLI',
                disabled: false,
            });
            refreshAllOpenWindows();
            return { mutated: true, text: `Simple Queue "${name}" (${target}, ${maxLimit}) berhasil ditambahkan` };
        }

        const pingMatch = cmd.match(/^ping\s+([^\s]+)$/i);
        if (pingMatch) {
            const res = evaluatePing(pingMatch[1]);
            const lines = [`  SEQ HOST                                     SIZE TTL TIME       STATUS`];
            for (let i = 0; i < 4; i++) {
                if (res.ok) {
                    const ms = Math.floor(Math.random() * 8) + 1;
                    lines.push(`    ${i} ${res.resolvedIp.padEnd(40)}   56  ${res.ttl || 64} ${ms}ms        reply`);
                } else {
                    lines.push(`    ${i} ${res.resolvedIp.padEnd(40)}                   timeout (${res.reason})`);
                }
            }
            lines.push(`    sent=4 received=${res.ok ? 4 : 0} packet-loss=${res.ok ? '0%' : '100%'}`);
            return { mutated: false, text: lines.join('\n') };
        }

        if (lower === 'export') {
            return { mutated: false, text: generateRscExport() };
        }

        return { mutated: false, text: `bad command name "${trimmed}" (ketik "help" untuk daftar perintah)` };
    }

    function renderTerminal(bodyEl) {
        if (bodyEl.querySelector('.wb-terminal')) return; // Keep existing terminal buffer
        bodyEl.innerHTML = `
            <div class="wb-toolbar py-1">
                <div class="wb-toolbar-group">
                    <button type="button" class="wb-tb-btn" id="btnCliExport"><i class="bi bi-file-code text-primary"></i><span>Export .rsc</span></button>
                    <button type="button" class="wb-tb-btn" id="btnCliDownloadRsc"><i class="bi bi-download text-success"></i><span>Download .rsc</span></button>
                    <button type="button" class="wb-tb-btn" id="btnCliClear"><i class="bi bi-eraser text-danger"></i><span>Clear</span></button>
                </div>
                <span class="small text-muted">Auto-sync GUI &amp; Database</span>
            </div>
            <div class="wb-terminal">
                <div class="wb-terminal-output" id="wbTermOut">  MMM      MMM       KKK                          TTTTTTTTTTT      KKK
  MMMM    MMMM       KKK                          TTTTTTTTTTT      KKK
  MMM MMMM MMM  III  KKK  KKK  RRRRRR     OOOOOO      TTT     III  KKK  KKK
  MMM  MM  MMM  III  KKKKK     RRR  RRR  OOO  OOO     TTT     III  KKKKK
  MMM      MMM  III  KKK KKK   RRRRRR    OOO  OOO     TTT     III  KKK KKK
  MMM      MMM  III  KKK  KKK  RRR  RRR   OOOOOO      TTT     III  KKK  KKK

  Virtual MikroTik RouterOS Simulator - AIJ SMKN 1 Kemlagi
  Ketik "help" untuk melihat daftar perintah CLI.
</div>
                <div class="wb-terminal-input-row">
                    <span class="wb-terminal-prompt">[admin@${esc(state.identity)}] &gt;</span>
                    <input type="text" class="wb-terminal-input" id="wbTermIn" autocomplete="off" spellcheck="false" placeholder="/ip address add address=192.168.10.1/24 interface=ether2">
                </div>
            </div>
        `;

        const outEl = bodyEl.querySelector('#wbTermOut');
        const inEl = bodyEl.querySelector('#wbTermIn');

        bodyEl.querySelector('#btnCliClear')?.addEventListener('click', () => { outEl.textContent = ''; inEl.focus(); });
        bodyEl.querySelector('#btnCliExport')?.addEventListener('click', () => {
            outEl.textContent += `\n[admin@${state.identity}] > export\n${generateRscExport()}\n`;
            outEl.scrollTop = outEl.scrollHeight;
            inEl.focus();
        });
        bodyEl.querySelector('#btnCliDownloadRsc')?.addEventListener('click', () => {
            const blob = new Blob([generateRscExport()], { type: 'text/plain;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `${state.identity.replace(/[^a-zA-Z0-9_-]/g, '_')}.rsc`;
            a.click();
            URL.revokeObjectURL(url);
        });

        inEl.addEventListener('keydown', async (e) => {
            if (e.key === 'ArrowUp') {
                if (cliHistory.length > 0 && cliHistoryIdx < cliHistory.length - 1) {
                    cliHistoryIdx += 1;
                    inEl.value = cliHistory[cliHistory.length - 1 - cliHistoryIdx];
                }
                e.preventDefault();
                return;
            }
            if (e.key === 'ArrowDown') {
                if (cliHistoryIdx > 0) {
                    cliHistoryIdx -= 1;
                    inEl.value = cliHistory[cliHistory.length - 1 - cliHistoryIdx];
                } else {
                    cliHistoryIdx = -1;
                    inEl.value = '';
                }
                e.preventDefault();
                return;
            }
            if (e.key === 'Enter') {
                const cmd = inEl.value;
                inEl.value = '';
                cliHistoryIdx = -1;
                if (cmd.trim().toLowerCase() === 'clear') {
                    outEl.textContent = '';
                    return;
                }
                if (cmd.trim()) cliHistory.push(cmd.trim());
                const promptBefore = `[admin@${state.identity}] > ${cmd}`;
                const res = runCliCommand(cmd);
                outEl.textContent += `\n${promptBefore}\n${res.text}\n`;
                if (res.mutated) {
                    const saved = await autoSaveAfterCli();
                    outEl.textContent += saved.ok
                        ? `  [sync] GUI Winbox & Database diperbarui.\n`
                        : `  [warn] Gagal menyimpan ke database: ${saved.message}\n`;
                }
                outEl.scrollTop = outEl.scrollHeight;
            }
        });
        setTimeout(() => inEl.focus(), 50);
    }

    // 11. Tools -> Ping Test (cek Gateway / ISP / Client / 8.8.8.8)
    function evaluatePing(target) {
        const clean = String(target || '').trim();
        const dnsMap = { 'google.com': '8.8.8.8', 'smkn1kemlagi.sch.id': '103.147.154.10', 'cloudflare.com': '1.1.1.1' };
        const resolvedIp = dnsMap[clean.toLowerCase()] || clean;
        const targetInt = ipToInt(resolvedIp);

        if (targetInt === null) {
            return { ok: false, resolvedIp: clean, reason: 'invalid host / IP address' };
        }

        const activeIps = state.ipAddresses.filter((a) => !a.disabled);
        if (activeIps.length === 0) {
            return { ok: false, resolvedIp, reason: 'belum ada IP Address aktif di Router' };
        }

        // 1. Cek jika target adalah IP PC Client
        for (const pcKey of Object.keys(state.topology.pcs || {})) {
            const pc = state.topology.pcs[pcKey];
            if (pc?.ip && pc.ip === resolvedIp) {
                const { cable, port } = getPcCableAndPort(pcKey);
                const lanIp = getActiveRouterIpForPort(port);
                if (!cable?.connected) {
                    return { ok: false, resolvedIp, reason: `kabel ${port} <-> ${pc.name} belum tersambung` };
                }
                if (!lanIp || !cidrContains(lanIp.address, pc.ip)) {
                    return { ok: false, resolvedIp, reason: `${pc.name} tidak satu subnet dengan ${port}` };
                }
                return { ok: true, resolvedIp, ttl: 128, reason: `reply dari ${pc.name} via ${port}` };
            }
        }

        // 2. Direct connected subnet atau IP Router sendiri / Gateway ISP
        for (const a of activeIps) {
            const iface = state.interfaces.find((i) => i.name === a.interface);
            if (iface && iface.disabled) continue;
            if (a.address.split('/')[0] === resolvedIp) {
                return { ok: true, resolvedIp, ttl: 64, reason: `local interface ${a.interface}` };
            }
            if (cidrContains(a.address, resolvedIp)) {
                return { ok: true, resolvedIp, ttl: 64, reason: `connected subnet via ${a.interface}` };
            }
        }

        // 3. Target Internet / Publik (misal 8.8.8.8): cek Default Route & Firewall NAT Masquerade
        const activeRoutes = state.routes.filter((r) => !r.disabled);
        const matchingRoute = activeRoutes.find((r) => r.dst_address === '0.0.0.0/0' || cidrContains(r.dst_address, resolvedIp));
        if (!matchingRoute) {
            return { ok: false, resolvedIp, reason: 'no route to host — Default Route (0.0.0.0/0) belum dikonfigurasi' };
        }

        const gwReachable = activeIps.some((a) => {
            const iface = state.interfaces.find((i) => i.name === a.interface);
            return (!iface || !iface.disabled) && cidrContains(a.address, matchingRoute.gateway);
        });
        if (!gwReachable) {
            return { ok: false, resolvedIp, reason: `gateway ${matchingRoute.gateway} tidak terjangkau dari IP WAN` };
        }

        const wanIface = findRouterInterfaceByBase('ether1');
        const hasMasq = state.firewallNat.some((f) =>
            !f.disabled
            && f.chain === 'srcnat'
            && f.action === 'masquerade'
            && (!f.out_interface || f.out_interface === 'ether1' || (wanIface && f.out_interface === wanIface.name))
        );
        if (!hasMasq) {
            return { ok: false, resolvedIp, reason: 'Firewall NAT (chain=srcnat out-interface=ether1 action=masquerade) belum aktif' };
        }

        return { ok: true, resolvedIp, ttl: 118, reason: `reply via gateway ${matchingRoute.gateway} + NAT masquerade` };
    }

    function renderPingTool(bodyEl) {
        if (bodyEl.querySelector('#pingToolForm')) return;
        bodyEl.innerHTML = `
            <div class="p-3 d-flex flex-column h-100">
                <form id="pingToolForm" class="row g-2 align-items-end mb-2">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold mb-1">Ping To (IP / Domain)</label>
                        <input type="text" id="pingTarget" class="form-control form-control-sm font-monospace" value="8.8.8.8" placeholder="8.8.8.8 atau 192.168.100.1" required>
                    </div>
                    <div class="col-sm-3">
                        <label class="form-label small fw-semibold mb-1">Count</label>
                        <input type="number" id="pingCount" class="form-control form-control-sm" value="4" min="1" max="10">
                    </div>
                    <div class="col-sm-3">
                        <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold">
                            <i class="bi bi-play-fill me-1"></i>Start
                        </button>
                    </div>
                </form>
                <div class="d-flex flex-wrap gap-1 mb-2">
                    <span class="small text-muted me-1">Cepat:</span>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-quick-ping="8.8.8.8">8.8.8.8 (Internet)</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-quick-ping="192.168.100.1">Gateway ISP</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="btnPingPc1">PC Client 1</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="btnPingPc2">PC Client 2</button>
                </div>
                <div class="flex-grow-1 bg-dark text-light rounded p-2 font-monospace small overflow-auto" id="pingOutput" style="white-space: pre-wrap;">Siap melakukan Ping Test. Masukkan IP tujuan lalu klik Start.</div>
            </div>
        `;

        const targetIn = bodyEl.querySelector('#pingTarget');
        bodyEl.querySelectorAll('[data-quick-ping]').forEach((b) => {
            b.addEventListener('click', () => { targetIn.value = b.dataset.quickPing; });
        });
        bodyEl.querySelector('#btnPingPc1')?.addEventListener('click', () => {
            const firstPc = Object.values(state.topology.pcs || {})[0];
            targetIn.value = firstPc?.ip || '192.168.10.10';
        });
        bodyEl.querySelector('#btnPingPc2')?.addEventListener('click', () => {
            const secondPc = Object.values(state.topology.pcs || {})[1];
            targetIn.value = secondPc?.ip || '192.168.20.10';
        });

        bodyEl.querySelector('#pingToolForm')?.addEventListener('submit', (e) => {
            e.preventDefault();
            const target = targetIn.value.trim();
            const count = Math.min(10, Math.max(1, Number(bodyEl.querySelector('#pingCount').value) || 4));
            const outEl = bodyEl.querySelector('#pingOutput');
            const res = evaluatePing(target);

            outEl.textContent = `Pinging ${target} (${res.resolvedIp})...\nSEQ  HOST                 SIZE  TTL  TIME    STATUS\n`;
            let seq = 0;
            const timer = setInterval(() => {
                if (res.ok) {
                    const ms = Math.floor(Math.random() * 12) + 1;
                    outEl.textContent += `${String(seq).padEnd(4)} ${res.resolvedIp.padEnd(20)} 56    ${String(res.ttl || 64).padEnd(4)} ${String(ms + 'ms').padEnd(7)} reply (${res.reason})\n`;
                } else {
                    outEl.textContent += `${String(seq).padEnd(4)} ${res.resolvedIp.padEnd(20)} --    --   timeout (${res.reason})\n`;
                }
                outEl.scrollTop = outEl.scrollHeight;
                seq += 1;
                if (seq >= count) {
                    clearInterval(timer);
                    outEl.textContent += `\n--- ${target} ping statistics ---\nsent=${count} received=${res.ok ? count : 0} packet-loss=${res.ok ? '0%' : '100%'}\n`;
                    outEl.scrollTop = outEl.scrollHeight;
                }
            }, 250);
        });
    }

    // -------------------------------------------------------------------------
    // Header AJAX Actions: Save Config, Reset Lab, Submit Tugas
    // -------------------------------------------------------------------------
    async function postAjax(url, payload = {}) {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                [csrfHeader]: csrfToken,
            },
            body: JSON.stringify(payload),
        });
        const data = await res.json().catch(() => ({}));
        if (data.csrf_token) {
            csrfToken = data.csrf_token;
        }
        if (!res.ok || data.status === 'error') {
            throw new Error(data.message || `Request gagal (HTTP ${res.status})`);
        }
        return data;
    }

    let lastSavedSnapshot = JSON.stringify(serializeStateForServer());
    let isDirty = false;
    let isSaving = false;
    let autoSaveTimer = null;

    function setDirtyState(dirty) {
        isDirty = Boolean(dirty);
        const dot = document.getElementById('unsaved-dot');
        if (dot) dot.classList.toggle('d-none', !isDirty);
    }

    function markClean() {
        lastSavedSnapshot = JSON.stringify(serializeStateForServer());
        setDirtyState(false);
        if (autoSaveTimer) {
            clearTimeout(autoSaveTimer);
            autoSaveTimer = null;
        }
    }

    function checkDirtyAndScheduleAutoSave() {
        const current = JSON.stringify(serializeStateForServer());
        if (current === lastSavedSnapshot) {
            setDirtyState(false);
            return;
        }
        setDirtyState(true);
        if (autoSaveTimer) clearTimeout(autoSaveTimer);
        autoSaveTimer = setTimeout(async () => {
            if (!isDirty || isSaving) return;
            isSaving = true;
            try {
                const saveUrl = BOOT.urls.apiSave || BOOT.urls.saveAjax;
                const data = await postAjax(saveUrl, serializeStateForServer());
                updateHeaderStatus(data.submission_status, data.updated_at);
                markClean();
                showToast('Draft tersimpan otomatis.', 'info');
            } catch {
                // Diamkan saat auto-save gagal agar tidak mengganggu; indikator unsaved tetap menyala
            } finally {
                isSaving = false;
            }
        }, 30000);
    }

    // Periksa perubahan tiap 2 detik agar semua modul (GUI, Topologi, PC, Identity) otomatis terdeteksi
    setInterval(checkDirtyAndScheduleAutoSave, 2000);

    window.addEventListener('beforeunload', (e) => {
        if (!isDirty) return;
        e.preventDefault();
        e.returnValue = '';
    });

    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            document.getElementById('btn-save-config')?.click();
        }
    });

    function updateHeaderStatus(status, updatedAt) {
        const badge = document.getElementById('header-submission-status');
        if (badge) {
            badge.className = 'badge ' + (status === 'dinilai' ? 'bg-success' : status === 'selesai' ? 'bg-warning text-dark' : 'bg-secondary');
            badge.textContent = status === 'dinilai' ? 'Dinilai' : status === 'selesai' ? 'Sudah Dikumpulkan' : 'Draft';
        }
        if (updatedAt) {
            const timePart = String(updatedAt).split(' ')[1] || updatedAt;
            document.querySelectorAll('#sidebar-last-saved').forEach((el) => {
                el.textContent = timePart;
            });
        }
    }

    document.getElementById('btn-save-config')?.addEventListener('click', async function () {
        if (isSaving) return;
        const btn = this;
        btn.disabled = true;
        isSaving = true;
        try {
            const saveUrl = BOOT.urls.apiSave || BOOT.urls.saveAjax;
            const data = await postAjax(saveUrl, serializeStateForServer());
            if (data.data) {
                state = buildStateFromConfig(data.data);
                refreshAllOpenWindows();
            }
            updateHeaderStatus(data.submission_status, data.updated_at);
            markClean();
            showToast(data.message || 'Konfigurasi berhasil disimpan!');
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            btn.disabled = false;
            isSaving = false;
        }
    });

    document.getElementById('btn-reset-lab')?.addEventListener('click', async function () {
        if (!confirm('Yakin ingin me-reset seluruh konfigurasi router pada lab ini ke kondisi awal default?')) return;
        const btn = this;
        btn.disabled = true;
        isSaving = true;
        try {
            const data = await postAjax(BOOT.urls.resetAjax, {});
            if (data.config) {
                state = buildStateFromConfig(data.config);
                refreshAllOpenWindows();
            }
            updateHeaderStatus(data.submission_status, data.updated_at);
            markClean();
            showToast(data.message || 'Lab berhasil di-reset.', 'warning');
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            btn.disabled = false;
            isSaving = false;
        }
    });

    document.getElementById('btn-submit-lab')?.addEventListener('click', async function () {
        if (!confirm('Kumpulkan konfigurasi praktikum ini ke Guru untuk dinilai otomatis (Auto-Check)?')) return;
        const btn = this;
        btn.disabled = true;
        isSaving = true;
        try {
            const data = await postAjax(BOOT.urls.submitAjax, serializeStateForServer());
            updateHeaderStatus(data.submission_status, data.updated_at);
            markClean();
            if (data.auto_grade) {
                const badge = document.getElementById('header-submission-status');
                if (badge) badge.textContent = `Dikumpulkan (Skor: ${data.auto_grade.skor}/100)`;
                showToast(`Tugas dikumpulkan! Skor Auto-Check: ${data.auto_grade.skor}/100. ${data.auto_grade.summary}`, data.auto_grade.skor >= 75 ? 'success' : 'warning');
            } else {
                showToast(data.message || 'Tugas berhasil dikumpulkan!');
            }
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            btn.disabled = false;
            isSaving = false;
        }
    });

    // -------------------------------------------------------------------------
    // Interactive Topology & Mini PC Client Engine
    // -------------------------------------------------------------------------
    let selectedPort = null; // { node, port }
    let topoZoom = window.innerWidth < 768 ? 0.55 : 1;
    let topoCollapsed = false;

    function findRouterInterfaceByBase(baseName) {
        return state.interfaces.find((i) => i.name.toLowerCase() === baseName.toLowerCase())
            || state.interfaces.find((i) => i.name.toLowerCase().startsWith(baseName.toLowerCase()));
    }

    function getActiveRouterIpForPort(baseName) {
        const iface = findRouterInterfaceByBase(baseName);
        if (!iface || iface.disabled) return null;
        return state.ipAddresses.find((a) => !a.disabled && a.interface === iface.name) || null;
    }

    function openPcWindow(pcId) {
        const pc = state.topology.pcs[pcId];
        if (!pc) return;
        const winKey = `pc-win:${pcId}`;
        if (!WINDOW_DEFS[winKey]) {
            WINDOW_DEFS[winKey] = { title: `Mini ${pc.name}`, icon: 'bi-pc-display', w: 540, h: 400 };
        }
        openWindow(winKey);
    }

    function openSwitchWindow(swId) {
        const sw = state.topology.switches?.[swId];
        if (!sw) return;
        const winKey = `switch-win:${swId}`;
        if (!WINDOW_DEFS[winKey]) {
            WINDOW_DEFS[winKey] = { title: `Switch: ${sw.name}`, icon: 'bi-hdd-network-fill', w: 690, h: 440 };
        }
        openWindow(winKey);
    }

    function openApWindow(apId) {
        const ap = state.topology.aps?.[apId];
        if (!ap) return;
        const winKey = `ap-win:${apId}`;
        if (!WINDOW_DEFS[winKey]) {
            WINDOW_DEFS[winKey] = { title: `AP: ${ap.name}`, icon: 'bi-wifi', w: 560, h: 470 };
        }
        openWindow(winKey);
    }

    function getCableById(id) {
        return (state.topology.links || []).find((c) => c.id === id);
    }

    function getIspCable() {
        return (state.topology.links || []).find((l) => {
            const nA = state.topology.nodes.find((n) => n.id === l.from);
            const nB = state.topology.nodes.find((n) => n.id === l.to);
            return (nA?.type === 'isp' && nB?.type === 'router') || (nB?.type === 'isp' && nA?.type === 'router');
        }) || null;
    }

    function getPcCableAndPort(pcId) {
        const links = state.topology.links || [];
        const direct = links.find((l) => l.from === pcId || l.to === pcId);
        if (!direct) return { cable: null, port: 'ether2' };
        const otherId = direct.from === pcId ? direct.to : direct.from;
        const otherNode = state.topology.nodes.find((n) => n.id === otherId);
        if (otherNode?.type === 'router') {
            const rPort = direct.from === otherId ? direct.fromPort : direct.toPort;
            return { cable: direct, port: rPort || 'ether2' };
        }
        // Jika PC lewat Switch / AP, cari kabel Switch/AP -> Router
        if (otherNode && (otherNode.type === 'switch' || otherNode.type === 'ap')) {
            if (otherNode.type === 'ap' && state.topology.aps?.[otherId]?.enabled === false) {
                return { cable: null, port: 'ether2' };
            }
            const uplink = links.find((l) => (l.from === otherId || l.to === otherId) && l.id !== direct.id);
            if (uplink && uplink.connected && direct.connected) {
                const rPort = uplink.from === otherId ? uplink.toPort : uplink.fromPort;
                return { cable: direct, port: rPort || 'ether2' };
            }
        }
        return { cable: direct, port: 'ether2' };
    }

    function syncPcDhcp(pcKey) {
        const pc = state.topology.pcs[pcKey];
        if (!pc || pc.mode !== 'dhcp') return false;

        const { cable, port } = getPcCableAndPort(pcKey);
        const iface = findRouterInterfaceByBase(port);
        if (!cable?.connected || !iface || iface.disabled) {
            pc.ip = '';
            pc.mask = '';
            pc.gateway = '';
            pc.dns = '';
            return false;
        }

        const dhcpSrv = state.dhcpServers.find((s) => !s.disabled && s.interface === iface.name);
        if (!dhcpSrv) {
            pc.ip = '';
            pc.mask = '';
            pc.gateway = '';
            pc.dns = '';
            return false;
        }

        const pool = state.dhcpPools.find((p) => !p.disabled && p.name === dhcpSrv.address_pool);
        if (!pool || !pool.ranges.includes('-')) {
            pc.ip = '';
            pc.mask = '';
            pc.gateway = '';
            pc.dns = '';
            return false;
        }

        const [startIp, endIp] = pool.ranges.split('-').map((s) => s.trim());
        const startInt = ipToInt(startIp);
        const endInt = ipToInt(endIp);
        if (startInt === null || endInt === null || startInt > endInt) return false;

        const offset = pcKey === 'pc1' ? 0 : 1;
        const desiredInt = Math.min(endInt, startInt + offset);
        const assignedIp = intToIp(desiredInt);

        const routerIpObj = getActiveRouterIpForPort(port);
        const matchingNet = state.dhcpNetworks.find((n) => !n.disabled && cidrContains(n.address, assignedIp));

        const prefix = matchingNet
            ? Number((matchingNet.address.split('/')[1]) || 24)
            : (routerIpObj ? Number((routerIpObj.address.split('/')[1]) || 24) : 24);

        pc.ip = assignedIp;
        pc.mask = prefixToMask(prefix);
        pc.gateway = matchingNet?.gateway || (routerIpObj ? routerIpObj.address.split('/')[0] : '');
        pc.dns = matchingNet?.dns_server || '8.8.8.8';

        // Sync lease record into Router DHCP Leases
        const existingLease = state.dhcpLeases.find((l) => l.mac_address === pc.mac);
        if (existingLease) {
            existingLease.address = pc.ip;
            existingLease.server = dhcpSrv.name;
            existingLease.host_name = pc.name;
            existingLease.status = 'bound';
        } else {
            state.dhcpLeases.push({
                id: nextId(state.dhcpLeases),
                address: pc.ip,
                mac_address: pc.mac,
                host_name: pc.name,
                server: dhcpSrv.name,
                status: 'bound',
                disabled: false,
            });
        }
        return true;
    }

    function syncAllPcDhcp() {
        Object.keys(state.topology.pcs || {}).forEach((pcId) => syncPcDhcp(pcId));
    }

    function getCableStatus(cableId) {
        const cable = getCableById(cableId);
        if (!cable || !cable.connected) return 'gray';

        const nA = state.topology.nodes.find((n) => n.id === cable.from);
        const nB = state.topology.nodes.find((n) => n.id === cable.to);
        if (!nA || !nB) return 'yellow';

        if ((nA.type === 'isp' && nB.type === 'router') || (nB.type === 'isp' && nA.type === 'router')) {
            const rPort = nA.type === 'router' ? cable.fromPort : cable.toPort;
            const wanIp = getActiveRouterIpForPort(rPort || 'ether1');
            return wanIp ? 'green' : 'yellow';
        }

        const pcNode = nA.type === 'pc' ? nA : (nB.type === 'pc' ? nB : null);
        if (pcNode) {
            const { port } = getPcCableAndPort(pcNode.id);
            const lanIp = getActiveRouterIpForPort(port);
            const pc = state.topology.pcs[pcNode.id];
            if (lanIp && pc?.ip && ipToInt(pc.ip) !== null && cidrContains(lanIp.address, pc.ip)) {
                return 'green';
            }
            return 'yellow';
        }

        const rNode = nA.type === 'router' ? nA : (nB.type === 'router' ? nB : null);
        if (rNode) {
            const rPort = nA.type === 'router' ? cable.fromPort : cable.toPort;
            return getActiveRouterIpForPort(rPort) ? 'green' : 'yellow';
        }
        return 'yellow';
    }

    function toggleCable(cableId, forceState = null) {
        const cable = getCableById(cableId);
        if (!cable) return;
        cable.connected = forceState !== null ? Boolean(forceState) : !cable.connected;
        syncAllPcDhcp();
        refreshAllOpenWindows();
    }

    function handleNodeConnectClick(nodeId) {
        if (!selectedPort) {
            selectedPort = { node: nodeId };
            renderWindowContent('topology');
            return;
        }
        if (selectedPort.node === nodeId) {
            selectedPort = null;
            renderWindowContent('topology');
            return;
        }
        const match = (state.topology.links || []).find((l) =>
            (l.from === selectedPort.node && l.to === nodeId) || (l.from === nodeId && l.to === selectedPort.node)
        );
        selectedPort = null;
        if (match) {
            toggleCable(match.id);
            showToast(match.connected ? `Kabel ${match.fromPort} ↔ ${match.toPort} disambungkan!` : `Kabel ${match.fromPort} ↔ ${match.toPort} diputus.`, match.connected ? 'success' : 'warning');
        } else {
            showToast('Tidak ada jalur kabel yang didefinisikan antara 2 perangkat tersebut pada jobsheet ini.', 'warning');
            renderWindowContent('topology');
        }
    }

    function renderTopology(bodyEl) {
        syncAllPcDhcp();
        const nodes = state.topology.nodes || [];
        const links = state.topology.links || [];
        const dotCls = (st) => st === 'green' ? 'dot-green' : st === 'yellow' ? 'dot-yellow' : '';

        const NODE_W = 156;
        const NODE_H = 112;
        const BOARD_PAD = 40;
        const computeBoardSize = () => {
            const maxX = nodes.reduce((m, n) => Math.max(m, (Number(n.x) || 0) + NODE_W), 680);
            const maxY = nodes.reduce((m, n) => Math.max(m, (Number(n.y) || 0) + NODE_H), 300);
            return {
                w: Math.max(760, Math.round(maxX + BOARD_PAD)),
                h: Math.max(360, Math.round(maxY + BOARD_PAD)),
            };
        };
        let boardSize = computeBoardSize();

        const TYPE_ICON = {
            isp:    'bi-cloud-fill text-info',
            router: 'bi-router-fill text-info',
            switch: 'bi-hdd-network text-light',
            pc:     'bi-pc-display text-warning',
            ap:     'bi-wifi text-success',
        };

        const quickBtnsHtml = links.map((l) => {
            const nA = nodes.find((n) => n.id === l.from);
            const nB = nodes.find((n) => n.id === l.to);
            return `
                <button type="button" class="btn btn-sm py-0 px-2 ${l.connected ? 'btn-success' : 'btn-outline-secondary text-light'}" data-quick-cable="${esc(l.id)}">
                    ${esc(nA?.label || l.from)} &harr; ${esc(nB?.label || l.to)}
                </button>
            `;
        }).join('');

        const getCableCoords = (l) => {
            const nA = nodes.find((n) => n.id === l.from);
            const nB = nodes.find((n) => n.id === l.to);
            if (!nA || !nB) return null;
            const x1 = Number(nA.x) + NODE_W / 2;
            const y1 = Number(nA.y) + 52;
            const x2 = Number(nB.x) + NODE_W / 2;
            const y2 = Number(nB.y) + 52;
            return { x1, y1, x2, y2, mx: (x1 + x2) / 2, my: (y1 + y2) / 2 - 8 };
        };

        const svgLinesHtml = links.map((l) => {
            const c = getCableCoords(l);
            if (!c) return '';
            const st = getCableStatus(l.id);
            return `
                <line x1="${c.x1}" y1="${c.y1}" x2="${c.x2}" y2="${c.y2}" class="wb-cable-line wb-cable-${st}" data-svg-cable="${esc(l.id)}"></line>
                <text x="${c.mx}" y="${c.my}" text-anchor="middle" class="wb-cable-label" data-svg-label="${esc(l.id)}">${esc(l.fromPort)} ↔ ${esc(l.toPort)}</text>
            `;
        }).join('');

        const nodesHtml = nodes.map((n) => {
            const iconCls = TYPE_ICON[n.type] || TYPE_ICON.pc;
            const isSel = selectedPort && selectedPort.node === n.id ? 'port-selected' : '';
            const attached = links.filter((l) => l.from === n.id || l.to === n.id);
            const bestStatus = attached.some((l) => getCableStatus(l.id) === 'green')
                ? 'green'
                : (attached.some((l) => getCableStatus(l.id) === 'yellow') ? 'yellow' : 'gray');

            let subtitle = '';
            let actionBtnHtml = '';
            if (n.type === 'router') {
                const e1 = getActiveRouterIpForPort('ether1')?.address || '-';
                const e2 = getActiveRouterIpForPort('ether2')?.address || '-';
                subtitle = `e1: ${esc(e1)}<br>e2: ${esc(e2)}`;
            } else if (n.type === 'pc') {
                const pc = state.topology.pcs[n.id];
                subtitle = `<span class="text-info font-monospace">${esc(pc?.ip || 'No IP')} (${(pc?.mode || 'dhcp').toUpperCase()})</span>`;
                actionBtnHtml = `<button type="button" class="btn btn-primary btn-sm py-0 px-2" style="font-size:0.66rem;line-height:1.45;" data-open-pc-btn="${esc(n.id)}">Buka PC</button>`;
            } else if (n.type === 'switch') {
                const sw = state.topology.switches?.[n.id];
                const activePorts = (sw?.ports || []).filter((p) => p.enabled).length;
                subtitle = sw?.vlanEnabled
                    ? `<span class="text-info">VLAN ON</span> &bull; ${activePorts} port`
                    : `${activePorts} port aktif`;
                actionBtnHtml = `<button type="button" class="btn btn-secondary btn-sm py-0 px-2" style="font-size:0.66rem;line-height:1.45;" data-open-switch-btn="${esc(n.id)}">Konfig</button>`;
            } else if (n.type === 'ap') {
                const ap = state.topology.aps?.[n.id];
                subtitle = ap?.enabled
                    ? `<span class="text-success text-truncate d-inline-block" style="max-width:130px;">${esc(ap.ssid)}</span>`
                    : '<span class="text-danger">Radio OFF</span>';
                actionBtnHtml = `<button type="button" class="btn btn-success btn-sm py-0 px-2" style="font-size:0.66rem;line-height:1.45;" data-open-ap-btn="${esc(n.id)}">Konfig</button>`;
            } else if (n.type === 'isp') {
                subtitle = 'Internet / 8.8.8.8';
            } else {
                subtitle = esc(n.type.toUpperCase());
            }

            const titleText = n.type === 'router'
                ? state.identity
                : (n.type === 'switch' ? (state.topology.switches?.[n.id]?.name || n.label)
                    : (n.type === 'ap' ? (state.topology.aps?.[n.id]?.name || n.label) : n.label));

            const openAttr = n.type === 'pc'
                ? `data-open-pc-id="${esc(n.id)}"`
                : (n.type === 'switch' ? `data-open-switch-id="${esc(n.id)}"`
                    : (n.type === 'ap' ? `data-open-ap-id="${esc(n.id)}"` : ''));

            return `
                <div class="wb-node" data-node-id="${esc(n.id)}" style="left:${Number(n.x)}px;top:${Number(n.y)}px;width:${NODE_W}px;" ${openAttr} title="Geser untuk memindahkan perangkat">
                    <div class="wb-node-icon"><i class="bi ${iconCls}"></i></div>
                    <div class="fw-bold small text-white text-truncate" title="${esc(titleText)}">${esc(titleText)}</div>
                    <div class="text-white-50" style="font-size:0.68rem;">${subtitle}</div>
                    <div class="wb-port-list">
                        <button type="button" class="wb-port-btn ${isSel}" data-connect-node="${esc(n.id)}" title="Klik 2 perangkat untuk sambung/putus kabel">
                            <span class="wb-port-dot ${dotCls(bestStatus)}"></span>Kabel
                        </button>
                        ${actionBtnHtml}
                    </div>
                </div>
            `;
        }).join('');

        bodyEl.innerHTML = `
            <div class="wb-topo-wrap">
                <div class="wb-topo-toolbar">
                    <div class="d-flex flex-wrap align-items-center gap-1">
                        <span class="small text-info fw-semibold me-1"><i class="bi bi-plug-fill me-1"></i>Kabel:</span>
                        ${quickBtnsHtml || '<span class="small text-muted">Tidak ada kabel</span>'}
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-1">
                        <div class="btn-group btn-group-sm" role="group" title="Zoom Topologi">
                            <button type="button" class="btn btn-sm py-0 px-2 btn-outline-light" id="btn-topo-zoom-out" title="Perkecil"><i class="bi bi-zoom-out"></i></button>
                            <button type="button" class="btn btn-sm py-0 px-2 btn-outline-light font-monospace" id="btn-topo-zoom-fit" title="Sesuaikan Layar">${Math.round(topoZoom * 100)}%</button>
                            <button type="button" class="btn btn-sm py-0 px-2 btn-outline-light" id="btn-topo-zoom-in" title="Perbesar"><i class="bi bi-zoom-in"></i></button>
                        </div>
                        <button type="button" class="btn btn-sm py-0 px-2 btn-outline-warning" id="btn-topo-collapse" title="Minimalkan / Tampilkan Gambar Topologi">
                            <i class="bi ${topoCollapsed ? 'bi-chevron-down' : 'bi-chevron-up'}"></i>
                            <span class="d-none d-sm-inline">${topoCollapsed ? 'Tampilkan' : 'Minimalkan'}</span>
                        </button>
                        <button type="button" class="btn btn-sm py-0 px-2 btn-outline-info" id="btn-connect-all">Sambung Semua</button>
                        <button type="button" class="btn btn-sm py-0 px-2 btn-outline-danger" id="btn-disconnect-all">Putus Semua</button>
                    </div>
                </div>

                <div class="wb-topo-stage ${topoCollapsed ? 'is-collapsed' : ''}" id="wbTopoStage">
                    <div class="wb-topo-zoom-shell" id="wbTopoZoomShell" style="width:${Math.round(boardSize.w * topoZoom)}px;height:${Math.round(boardSize.h * topoZoom)}px;">
                    <div class="wb-topo-board" id="wbTopoBoard" style="width:${boardSize.w}px;height:${boardSize.h}px;transform:scale(${topoZoom});">
                        <svg class="wb-topo-svg" id="wbTopoSvg" viewBox="0 0 ${boardSize.w} ${boardSize.h}" preserveAspectRatio="none">
                            ${svgLinesHtml}
                        </svg>
                        ${nodesHtml}
                    </div>
                    </div>
                </div>

                <div class="wb-topo-legend">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <span><span class="wb-port-dot me-1"></span>Abu-abu: Belum tersambung</span>
                        <span><span class="wb-port-dot dot-yellow me-1"></span>Kuning: Tersambung fisik</span>
                        <span><span class="wb-port-dot dot-green me-1"></span>Hijau: Terhubung &amp; Aktif</span>
                    </div>
                    <span class="text-info">${selectedPort ? 'Pilih perangkat tujuan untuk sambung/putus kabel...' : 'Geser perangkat / latar untuk atur posisi &bull; Mode: ' + (state.topology.mode === 'rakit_sendiri' ? 'Rakit Sendiri' : 'Terhubung')}</span>
                </div>
            </div>
        `;

        const shellEl = bodyEl.querySelector('#wbTopoZoomShell');
        const boardEl = bodyEl.querySelector('#wbTopoBoard');
        const svgEl = bodyEl.querySelector('#wbTopoSvg');
        const fitBtn = bodyEl.querySelector('#btn-topo-zoom-fit');

        const syncBoardDimensions = () => {
            boardSize = computeBoardSize();
            if (shellEl) {
                shellEl.style.width = `${Math.round(boardSize.w * topoZoom)}px`;
                shellEl.style.height = `${Math.round(boardSize.h * topoZoom)}px`;
            }
            if (boardEl) {
                boardEl.style.width = `${boardSize.w}px`;
                boardEl.style.height = `${boardSize.h}px`;
            }
            if (svgEl) {
                svgEl.setAttribute('viewBox', `0 0 ${boardSize.w} ${boardSize.h}`);
            }
        };

        const redrawSvgCables = () => {
            links.forEach((l) => {
                const c = getCableCoords(l);
                if (!c) return;
                const line = svgEl?.querySelector(`[data-svg-cable="${CSS.escape(l.id)}"]`);
                if (line) {
                    line.setAttribute('x1', c.x1);
                    line.setAttribute('y1', c.y1);
                    line.setAttribute('x2', c.x2);
                    line.setAttribute('y2', c.y2);
                }
                const label = svgEl?.querySelector(`[data-svg-label="${CSS.escape(l.id)}"]`);
                if (label) {
                    label.setAttribute('x', c.mx);
                    label.setAttribute('y', c.my);
                }
            });
        };

        // Bind Zoom, Fit, Collapse & Drag-to-Pan
        const applyTopoZoom = (nextZoom) => {
            topoZoom = Math.min(1.5, Math.max(0.4, Number(nextZoom.toFixed(2))));
            syncBoardDimensions();
            if (boardEl) boardEl.style.transform = `scale(${topoZoom})`;
            if (fitBtn) fitBtn.textContent = `${Math.round(topoZoom * 100)}%`;
        };

        bodyEl.querySelector('#btn-topo-zoom-out')?.addEventListener('click', () => applyTopoZoom(topoZoom - 0.1));
        bodyEl.querySelector('#btn-topo-zoom-in')?.addEventListener('click', () => applyTopoZoom(topoZoom + 0.1));
        bodyEl.querySelector('#btn-topo-zoom-fit')?.addEventListener('click', () => {
            const stage = bodyEl.querySelector('#wbTopoStage');
            const availW = stage ? Math.max(280, stage.clientWidth - 32) : boardSize.w;
            const fit = Math.min(1, Math.max(0.42, availW / boardSize.w));
            applyTopoZoom(fit);
        });
        bodyEl.querySelector('#btn-topo-collapse')?.addEventListener('click', () => {
            topoCollapsed = !topoCollapsed;
            renderWindowContent('topology');
        });

        // Drag-to-Pan on empty background
        const stageEl = bodyEl.querySelector('#wbTopoStage');
        if (stageEl) {
            let panning = false;
            let panStartX = 0;
            let panStartY = 0;
            let startScrollL = 0;
            let startScrollT = 0;

            stageEl.addEventListener('pointerdown', (e) => {
                if (e.button !== 0 || e.target.closest('button, .wb-node, .wb-cable-line')) return;
                panning = true;
                panStartX = e.clientX;
                panStartY = e.clientY;
                startScrollL = stageEl.scrollLeft;
                startScrollT = stageEl.scrollTop;
                stageEl.classList.add('is-panning');
                stageEl.setPointerCapture?.(e.pointerId);
            });
            stageEl.addEventListener('pointermove', (e) => {
                if (!panning) return;
                stageEl.scrollLeft = startScrollL - (e.clientX - panStartX);
                stageEl.scrollTop = startScrollT - (e.clientY - panStartY);
            });
            const stopPan = () => {
                panning = false;
                stageEl.classList.remove('is-panning');
            };
            stageEl.addEventListener('pointerup', stopPan);
            stageEl.addEventListener('pointercancel', stopPan);
        }

        // Drag individual topology nodes (mouse & touch)
        bodyEl.querySelectorAll('.wb-node[data-node-id]').forEach((nodeEl) => {
            const nodeId = nodeEl.dataset.nodeId;
            const nodeObj = nodes.find((n) => n.id === nodeId);
            if (!nodeObj) return;

            let dragging = false;
            let moved = false;
            let startX = 0;
            let startY = 0;
            let origX = 0;
            let origY = 0;

            nodeEl.addEventListener('pointerdown', (e) => {
                if (e.button !== 0 || e.target.closest('button')) return;
                e.stopPropagation();
                dragging = true;
                moved = false;
                startX = e.clientX;
                startY = e.clientY;
                origX = Number(nodeObj.x) || 0;
                origY = Number(nodeObj.y) || 0;
                nodeEl.classList.add('is-dragging');
                nodeEl.setPointerCapture?.(e.pointerId);
            });

            nodeEl.addEventListener('pointermove', (e) => {
                if (!dragging) return;
                const dx = (e.clientX - startX) / (topoZoom || 1);
                const dy = (e.clientY - startY) / (topoZoom || 1);
                if (!moved && Math.hypot(dx, dy) < 4) return;
                moved = true;
                const nextX = Math.max(8, Math.round(origX + dx));
                const nextY = Math.max(8, Math.round(origY + dy));
                nodeObj.x = nextX;
                nodeObj.y = nextY;
                nodeEl.style.left = `${nextX}px`;
                nodeEl.style.top = `${nextY}px`;
                syncBoardDimensions();
                redrawSvgCables();
            });

            const finishDrag = () => {
                if (!dragging) return;
                dragging = false;
                nodeEl.classList.remove('is-dragging');
                if (moved) {
                    nodeEl.dataset.justDragged = '1';
                    setTimeout(() => { delete nodeEl.dataset.justDragged; }, 80);
                }
            };

            nodeEl.addEventListener('pointerup', finishDrag);
            nodeEl.addEventListener('pointercancel', finishDrag);
        });

        // Bind quick cable toggles
        bodyEl.querySelectorAll('[data-quick-cable]').forEach((btn) => {
            btn.addEventListener('click', () => toggleCable(btn.dataset.quickCable));
        });
        bodyEl.querySelector('#btn-connect-all')?.addEventListener('click', () => {
            (state.topology.links || []).forEach((c) => { c.connected = true; });
            syncAllPcDhcp();
            refreshAllOpenWindows();
            showToast('Semua kabel topologi berhasil disambungkan.');
        });
        bodyEl.querySelector('#btn-disconnect-all')?.addEventListener('click', () => {
            (state.topology.links || []).forEach((c) => { c.connected = false; });
            syncAllPcDhcp();
            refreshAllOpenWindows();
            showToast('Semua kabel topologi diputus.', 'warning');
        });

        bodyEl.querySelectorAll('[data-svg-cable]').forEach((path) => {
            path.addEventListener('click', () => toggleCable(path.dataset.svgCable));
        });

        bodyEl.querySelectorAll('[data-connect-node]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                handleNodeConnectClick(btn.dataset.connectNode);
            });
        });

        bodyEl.querySelectorAll('[data-open-pc-btn]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                openPcWindow(btn.dataset.openPcBtn);
            });
        });

        bodyEl.querySelectorAll('[data-open-switch-btn]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                openSwitchWindow(btn.dataset.openSwitchBtn);
            });
        });

        bodyEl.querySelectorAll('[data-open-ap-btn]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                openApWindow(btn.dataset.openApBtn);
            });
        });

        bodyEl.querySelectorAll('[data-open-pc-id]').forEach((node) => {
            node.addEventListener('click', () => {
                if (node.dataset.justDragged === '1') return;
                openPcWindow(node.dataset.openPcId);
            });
        });

        bodyEl.querySelectorAll('[data-open-switch-id]').forEach((node) => {
            node.addEventListener('click', () => {
                if (node.dataset.justDragged === '1') return;
                openSwitchWindow(node.dataset.openSwitchId);
            });
        });

        bodyEl.querySelectorAll('[data-open-ap-id]').forEach((node) => {
            node.addEventListener('click', () => {
                if (node.dataset.justDragged === '1') return;
                openApWindow(node.dataset.openApId);
            });
        });
    }

    // Mini PC Client Network Logic (ipconfig & ping)
    function evaluatePcPing(pcKey, target) {
        const pc = state.topology.pcs[pcKey];
        const { cable, port } = getPcCableAndPort(pcKey);
        const clean = String(target || '').trim();
        const dnsMap = { 'google.com': '8.8.8.8', 'cloudflare.com': '1.1.1.1', 'smkn1kemlagi.sch.id': '103.147.154.10' };
        const resolvedIp = dnsMap[clean.toLowerCase()] || clean;

        if (!cable?.connected) {
            return { ok: false, resolvedIp, lines: ['PING: transmit failed. General failure.', '[Diagnostik: Kabel LAN PC belum tersambung ke Router]'] };
        }
        if (!pc.ip || ipToInt(pc.ip) === null) {
            return { ok: false, resolvedIp, lines: ['PING: transmit failed. General failure.', '[Diagnostik: PC belum memiliki IP Address. Aktifkan DHCP Server atau atur Static IP]'] };
        }
        if (ipToInt(resolvedIp) === null) {
            return { ok: false, resolvedIp, lines: [`Ping request could not find host ${clean}. Please check the name and try again.`] };
        }

        // Ping self
        if (resolvedIp === pc.ip || resolvedIp === '127.0.0.1') {
            return { ok: true, resolvedIp, ttl: 128, ms: 1 };
        }

        const routerLanIface = findRouterInterfaceByBase(port);
        const routerLanIpObj = getActiveRouterIpForPort(port);
        if (!routerLanIface || routerLanIface.disabled) {
            return { ok: false, resolvedIp, lines: ['Request timed out.', `[Diagnostik: Interface Router ${port} dalam kondisi disabled]`] };
        }
        if (!routerLanIpObj) {
            return { ok: false, resolvedIp, lines: ['Request timed out.', `[Diagnostik: Interface Router ${port} belum memiliki IP Address aktif]`] };
        }

        const routerLanIp = routerLanIpObj.address.split('/')[0];
        const sameSubnetWithRouter = cidrContains(routerLanIpObj.address, pc.ip);

        // Ping Gateway (Router LAN interface IP)
        if (resolvedIp === routerLanIp) {
            if (!sameSubnetWithRouter) {
                return { ok: false, resolvedIp, lines: ['Destination host unreachable.', `[Diagnostik: IP PC (${pc.ip}) tidak satu subnet dengan ${port} (${routerLanIpObj.address})]`] };
            }
            return { ok: true, resolvedIp, ttl: 64, ms: 1 };
        }

        // Ping other PC Client
        const otherKey = pcKey === 'pc1' ? 'pc2' : 'pc1';
        const otherPc = state.topology.pcs[otherKey];
        if (otherPc?.ip && resolvedIp === otherPc.ip) {
            const otherLink = getPcCableAndPort(otherKey);
            const otherLanIpObj = getActiveRouterIpForPort(otherLink.port);
            if (!sameSubnetWithRouter || pc.gateway !== routerLanIp) {
                return { ok: false, resolvedIp, lines: ['Destination host unreachable.', '[Diagnostik: Pastikan IP & Gateway PC ini benar]'] };
            }
            if (!otherLink.cable?.connected || !otherLanIpObj || !cidrContains(otherLanIpObj.address, otherPc.ip)) {
                return { ok: false, resolvedIp, lines: ['Request timed out.', `[Diagnostik: ${otherPc.name} belum terhubung atau konfigurasi IP/subnet belum cocok]`] };
            }
            return { ok: true, resolvedIp, ttl: 63, ms: 2 };
        }

        // Ping Internet (8.8.8.8 or external IP)
        if (!sameSubnetWithRouter) {
            return { ok: false, resolvedIp, lines: ['Destination host unreachable.', `[Diagnostik: IP PC (${pc.ip}) tidak satu subnet dengan Gateway ${port} (${routerLanIpObj.address})]`] };
        }
        if (pc.gateway !== routerLanIp) {
            return { ok: false, resolvedIp, lines: ['Destination host unreachable.', `[Diagnostik: Default Gateway PC (${pc.gateway || 'kosong'}) harus mengarah ke IP ${port} (${routerLanIp})]`] };
        }

        // Check Cloud/NAT <-> ether1 cable & WAN IP
        const ispCable = getIspCable();
        if (ispCable && !ispCable.connected) {
            return { ok: false, resolvedIp, lines: ['Request timed out.', '[Diagnostik: Kabel Cloud/NAT ISP <-> Router ether1 belum tersambung]'] };
        }
        const wanIface = findRouterInterfaceByBase('ether1');
        const wanIpObj = getActiveRouterIpForPort('ether1');
        if (!wanIface || wanIface.disabled || !wanIpObj) {
            return { ok: false, resolvedIp, lines: ['Request timed out.', '[Diagnostik: Interface ether1 belum aktif atau belum memiliki IP Address WAN]'] };
        }

        // Check Default Route (0.0.0.0/0)
        const defRoute = state.routes.find((r) => !r.disabled && r.dst_address === '0.0.0.0/0' && ipToInt(r.gateway) !== null);
        if (!defRoute) {
            return { ok: false, resolvedIp, lines: ['Request timed out.', '[Diagnostik: Default Route (0.0.0.0/0) di Router IP -> Routes belum dikonfigurasi/aktif]'] };
        }

        // Check Firewall NAT srcnat out-interface=ether1 action=masquerade
        const hasMasq = state.firewallNat.some((f) =>
            !f.disabled
            && f.chain === 'srcnat'
            && f.action === 'masquerade'
            && (f.out_interface === wanIface.name || f.out_interface === 'ether1')
        );
        if (!hasMasq) {
            return { ok: false, resolvedIp, lines: ['Request timed out.', '[Diagnostik: Firewall NAT (chain=srcnat, out-interface=ether1, action=masquerade) belum aktif]'] };
        }

        return { ok: true, resolvedIp, ttl: 118, ms: 12 };
    }

    function renderPcClient(bodyEl, key, pcKey) {
        const win = openWindows.get(key);
        const tab = win.subtab || 'ip';
        syncPcDhcp(pcKey);
        const pc = state.topology.pcs[pcKey];
        const { cable, port } = getPcCableAndPort(pcKey);

        const subtabsHtml = `
            <div class="wb-subtabs">
                <button type="button" class="wb-subtab-btn ${tab === 'ip' ? 'active' : ''}" data-pc-tab="ip"><i class="bi bi-sliders me-1"></i>Konfigurasi IP</button>
                <button type="button" class="wb-subtab-btn ${tab === 'cmd' ? 'active' : ''}" data-pc-tab="cmd"><i class="bi bi-terminal me-1"></i>Terminal / CMD</button>
            </div>
        `;

        if (tab === 'cmd') {
            bodyEl.innerHTML = `
                ${subtabsHtml}
                <div class="wb-pc-cmd">
                    <div class="wb-pc-cmd-out" id="pcCmdOut-${pcKey}">Microsoft Windows [Virtual PC Simulator - ${esc(pc.name)}]
Terhubung ke: Router ${esc(port)} (${cable?.connected ? 'Connected' : 'Disconnected'})
Ketik "ipconfig", "ping 8.8.8.8", "ping [gateway]", atau "help".
</div>
                    <div class="wb-terminal-input-row">
                        <span class="text-light fw-bold">C:\\Users\\${pcKey.toUpperCase()}&gt;</span>
                        <input type="text" class="wb-terminal-input text-white" id="pcCmdIn-${pcKey}" autocomplete="off" spellcheck="false" placeholder="ipconfig atau ping 8.8.8.8">
                    </div>
                </div>
            `;

            bodyEl.querySelectorAll('[data-pc-tab]').forEach((b) => {
                b.addEventListener('click', () => {
                    win.subtab = b.dataset.pcTab;
                    renderWindowContent(key);
                });
            });

            const outEl = bodyEl.querySelector(`#pcCmdOut-${pcKey}`);
            const inEl = bodyEl.querySelector(`#pcCmdIn-${pcKey}`);
            inEl.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') return;
                const raw = inEl.value.trim();
                inEl.value = '';
                const lower = raw.toLowerCase();
                if (!raw) return;

                if (lower === 'cls' || lower === 'clear') {
                    outEl.textContent = '';
                    return;
                }

                let response = '';
                if (lower === 'help') {
                    response = 'Perintah tersedia:\n  ipconfig          - Tampilkan konfigurasi IP, Gateway & DNS\n  ipconfig /renew   - Minta ulang IP dari DHCP Server\n  ping <IP>         - Uji konektivitas (contoh: ping 8.8.8.8)\n  cls               - Bersihkan layar';
                } else if (lower === 'ipconfig' || lower === 'ipconfig /renew') {
                    if (lower === 'ipconfig /renew' && pc.mode === 'dhcp') {
                        syncPcDhcp(pcKey);
                        refreshAllOpenWindows();
                    }
                    if (!cable?.connected) {
                        response = `\nEthernet adapter Local Area Connection (${port}):\n   Media State . . . . . . . . . . . : Media disconnected\n`;
                    } else {
                        response = `\nEthernet adapter Local Area Connection (${port}):\n   Mode  . . . . . . . . . . . . . . : ${pc.mode === 'dhcp' ? 'DHCP Client' : 'Static IP'}\n   Physical Address (MAC)  . . . . . : ${pc.mac}\n   IPv4 Address  . . . . . . . . . . : ${pc.ip || '(Belum mendapatkan IP)'}\n   Subnet Mask . . . . . . . . . . . : ${pc.mask || '-'}\n   Default Gateway . . . . . . . . . : ${pc.gateway || '-'}\n   DNS Servers . . . . . . . . . . . : ${pc.dns || '-'}\n`;
                    }
                } else if (lower.startsWith('ping ')) {
                    const target = raw.slice(5).trim();
                    const res = evaluatePcPing(pcKey, target);
                    const lines = [`\nPinging ${target} [${res.resolvedIp}] with 32 bytes of data:`];
                    if (res.ok) {
                        for (let i = 0; i < 4; i++) {
                            const jitter = Math.floor(Math.random() * 4);
                            lines.push(`Reply from ${res.resolvedIp}: bytes=32 time=${res.ms + jitter}ms TTL=${res.ttl}`);
                        }
                        lines.push(`\nPing statistics for ${res.resolvedIp}:\n    Packets: Sent = 4, Received = 4, Lost = 0 (0% loss)`);
                    } else {
                        for (let i = 0; i < 4; i++) lines.push(res.lines[0]);
                        if (res.lines[1]) lines.push(res.lines[1]);
                        lines.push(`\nPing statistics for ${res.resolvedIp}:\n    Packets: Sent = 4, Received = 0, Lost = 4 (100% loss)`);
                    }
                    response = lines.join('\n');
                } else {
                    response = `'${raw}' is not recognized as an internal or external command. Ketik "help".`;
                }

                outEl.textContent += `\nC:\\Users\\${pcKey.toUpperCase()}> ${raw}\n${response}\n`;
                outEl.scrollTop = outEl.scrollHeight;
            });
            setTimeout(() => inEl.focus(), 50);
            return;
        }

        // Tab Konfigurasi IP
        bodyEl.innerHTML = `
            ${subtabsHtml}
            <div class="p-3 overflow-auto">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <div>
                        <span class="fw-bold">${esc(pc.name)}</span>
                        <span class="badge ms-1 ${cable?.connected ? 'bg-success' : 'bg-secondary'}">${cable?.connected ? `Terhubung ke ${port}` : 'Kabel Terputus'}</span>
                    </div>
                    <code class="small text-muted">${esc(pc.mac)}</code>
                </div>

                <form id="pcIpForm-${pcKey}">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold d-block">Mode IP Address</label>
                        <div class="btn-group btn-group-sm w-100" role="group">
                            <input type="radio" class="btn-check" name="mode" id="modeDhcp-${pcKey}" value="dhcp" ${pc.mode === 'dhcp' ? 'checked' : ''}>
                            <label class="btn btn-outline-primary" for="modeDhcp-${pcKey}"><i class="bi bi-magic me-1"></i>DHCP Client (Otomatis)</label>

                            <input type="radio" class="btn-check" name="mode" id="modeStatic-${pcKey}" value="static" ${pc.mode === 'static' ? 'checked' : ''}>
                            <label class="btn btn-outline-primary" for="modeStatic-${pcKey}"><i class="bi bi-pencil me-1"></i>Static IP (Manual)</label>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">IPv4 Address</label>
                            <input type="text" name="ip" class="form-control form-control-sm font-monospace" value="${esc(pc.ip)}" placeholder="192.168.10.10" ${pc.mode === 'dhcp' ? 'readonly' : ''}>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Subnet Mask</label>
                            <input type="text" name="mask" class="form-control form-control-sm font-monospace" value="${esc(pc.mask || '255.255.255.0')}" placeholder="255.255.255.0" ${pc.mode === 'dhcp' ? 'readonly' : ''}>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Default Gateway</label>
                            <input type="text" name="gateway" class="form-control form-control-sm font-monospace" value="${esc(pc.gateway)}" placeholder="192.168.10.1" ${pc.mode === 'dhcp' ? 'readonly' : ''}>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">DNS Server</label>
                            <input type="text" name="dns" class="form-control form-control-sm font-monospace" value="${esc(pc.dns)}" placeholder="8.8.8.8" ${pc.mode === 'dhcp' ? 'readonly' : ''}>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center">
                        ${pc.mode === 'dhcp'
                            ? `<button type="button" class="btn btn-sm btn-info text-dark fw-semibold" id="btnRenewDhcp-${pcKey}"><i class="bi bi-arrow-repeat me-1"></i>Renew DHCP</button>`
                            : `<button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="bi bi-check-lg me-1"></i>Apply Static IP</button>`}
                        <button type="button" class="btn btn-sm btn-dark" data-pc-tab="cmd"><i class="bi bi-terminal me-1"></i>Buka CMD</button>
                    </div>
                </form>
            </div>
        `;

        bodyEl.querySelectorAll('[data-pc-tab]').forEach((b) => {
            b.addEventListener('click', () => {
                win.subtab = b.dataset.pcTab;
                renderWindowContent(key);
            });
        });

        bodyEl.querySelectorAll(`input[name="mode"]`).forEach((radio) => {
            radio.addEventListener('change', () => {
                pc.mode = radio.value;
                if (pc.mode === 'dhcp') {
                    const got = syncPcDhcp(pcKey);
                    showToast(got ? `${pc.name} mendapat IP DHCP: ${pc.ip}` : 'DHCP Client aktif, menunggu DHCP Server aktif & kabel tersambung.', got ? 'success' : 'warning');
                }
                refreshAllOpenWindows();
            });
        });

        bodyEl.querySelector(`#btnRenewDhcp-${pcKey}`)?.addEventListener('click', () => {
            const got = syncPcDhcp(pcKey);
            refreshAllOpenWindows();
            showToast(got ? `DHCP Renew sukses! IP: ${pc.ip}` : 'Gagal mendapatkan IP DHCP. Pastikan kabel & DHCP Server aktif.', got ? 'success' : 'warning');
        });

        bodyEl.querySelector(`#pcIpForm-${pcKey}`)?.addEventListener('submit', (e) => {
            e.preventDefault();
            const fd = Object.fromEntries(new FormData(e.target).entries());
            if (fd.ip && ipToInt(fd.ip) === null) {
                showToast('Format IP Address tidak valid.', 'error');
                return;
            }
            pc.ip = fd.ip.trim();
            pc.mask = fd.mask.trim() || '255.255.255.0';
            pc.gateway = fd.gateway.trim();
            pc.dns = fd.dns.trim();
            refreshAllOpenWindows();
            showToast(`Static IP ${pc.name} disimpan (${pc.ip || 'kosong'}).`);
        });
    }

    // -------------------------------------------------------------------------
    // Switch (Manageable) Configuration Panel
    // -------------------------------------------------------------------------
    function renderSwitchClient(bodyEl, key, swKey) {
        const win = openWindows.get(key);
        const sw = state.topology.switches?.[swKey];
        if (!sw) {
            bodyEl.innerHTML = '<div class="p-3 text-muted small">Data Switch tidak ditemukan.</div>';
            return;
        }
        const tab = win.subtab || 'ports';
        const attachedLinks = (state.topology.links || []).filter((l) => l.from === swKey || l.to === swKey);
        const connectedPorts = new Set(
            attachedLinks
                .filter((l) => l.connected)
                .map((l) => (l.from === swKey ? l.fromPort : l.toPort))
        );

        const subtabsHtml = `
            <div class="wb-subtabs">
                <button type="button" class="wb-subtab-btn ${tab === 'ports' ? 'active' : ''}" data-sw-tab="ports"><i class="bi bi-ethernet me-1"></i>Port &amp; VLAN</button>
                <button type="button" class="wb-subtab-btn ${tab === 'general' ? 'active' : ''}" data-sw-tab="general"><i class="bi bi-sliders me-1"></i>Pengaturan Umum</button>
            </div>
        `;

        if (tab === 'general') {
            bodyEl.innerHTML = `
                ${subtabsHtml}
                <div class="p-3 overflow-auto flex-grow-1">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <div>
                            <div class="fw-bold small">${esc(sw.name)}</div>
                            <div class="text-muted" style="font-size:0.75rem;">Kabel terhubung: <strong>${attachedLinks.filter((l) => l.connected).length} / ${attachedLinks.length}</strong></div>
                        </div>
                        <span class="badge ${sw.vlanEnabled ? 'bg-info text-dark' : 'bg-secondary'}">${sw.vlanEnabled ? 'VLAN Filtering: ON' : 'Uncontrolled / Switch L2'}</span>
                    </div>
                    <form id="swGeneralForm-${esc(swKey)}" class="row g-2">
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Nama / Hostname Switch</label>
                            <input type="text" name="name" class="form-control form-control-sm" value="${esc(sw.name)}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Management IP (Opsional, CIDR)</label>
                            <input type="text" name="mgmtIp" class="form-control form-control-sm font-monospace" value="${esc(sw.mgmtIp)}" placeholder="Contoh: 192.168.10.2/24">
                        </div>
                        <div class="col-12 pt-1">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="swVlanToggle-${esc(swKey)}" name="vlanEnabled" ${sw.vlanEnabled ? 'checked' : ''}>
                                <label class="form-check-label small fw-semibold" for="swVlanToggle-${esc(swKey)}">Aktifkan Mode Managed VLAN (802.1Q)</label>
                            </div>
                            <div class="form-text" style="font-size:0.74rem;">Saat aktif, setiap port dapat diatur sebagai mode <code>access</code> atau <code>trunk</code> dengan VLAN ID (1–4094).</div>
                        </div>
                        <div class="col-12 pt-2">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Simpan Pengaturan</button>
                        </div>
                    </form>
                </div>
            `;

            bodyEl.querySelectorAll('[data-sw-tab]').forEach((b) => {
                b.addEventListener('click', () => {
                    win.subtab = b.dataset.swTab;
                    renderWindowContent(key);
                });
            });

            bodyEl.querySelector(`#swGeneralForm-${CSS.escape(swKey)}`)?.addEventListener('submit', (e) => {
                e.preventDefault();
                const fd = new FormData(e.target);
                const mgmtIp = String(fd.get('mgmtIp') || '').trim();
                if (mgmtIp && !isValidCidr(mgmtIp)) {
                    showToast('Format Management IP harus CIDR valid (contoh: 192.168.10.2/24).', 'error');
                    return;
                }
                sw.name = String(fd.get('name') || '').trim() || sw.name;
                sw.mgmtIp = mgmtIp;
                sw.vlanEnabled = fd.get('vlanEnabled') === 'on';
                if (WINDOW_DEFS[key]) {
                    WINDOW_DEFS[key].title = `Switch: ${sw.name}`;
                    const titleEl = win.el.querySelector('.wb-win-title span');
                    if (titleEl) titleEl.textContent = WINDOW_DEFS[key].title;
                }
                refreshAllOpenWindows();
                showToast(`Pengaturan ${sw.name} disimpan.`);
            });
            return;
        }

        const rowsHtml = sw.ports.map((p, idx) => {
            const linked = connectedPorts.has(p.name);
            return `
                <tr>
                    <td class="font-monospace fw-semibold">
                        <span class="wb-port-dot ${!p.enabled ? '' : (linked ? 'dot-green' : 'dot-yellow')} me-1" title="${!p.enabled ? 'Disabled' : (linked ? 'Link Up' : 'No Cable')}"></span>
                        ${esc(p.name)}
                    </td>
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input" data-sw-port-enabled="${idx}" ${p.enabled ? 'checked' : ''} title="Aktifkan/Nonaktifkan port">
                    </td>
                    <td>
                        <select class="form-select form-select-sm py-0" data-sw-port-mode="${idx}" ${sw.vlanEnabled ? '' : 'disabled'}>
                            <option value="access" ${p.mode === 'access' ? 'selected' : ''}>access</option>
                            <option value="trunk" ${p.mode === 'trunk' ? 'selected' : ''}>trunk</option>
                        </select>
                    </td>
                    <td style="width:92px;">
                        <input type="number" min="1" max="4094" class="form-control form-control-sm py-0 font-monospace" data-sw-port-vlan="${idx}" value="${Number(p.vlanId) || 1}" ${sw.vlanEnabled ? '' : 'disabled'}>
                    </td>
                    <td>
                        <input type="text" class="form-control form-control-sm py-0" data-sw-port-comment="${idx}" value="${esc(p.comment || '')}" placeholder="Keterangan...">
                    </td>
                </tr>
            `;
        }).join('');

        bodyEl.innerHTML = `
            ${subtabsHtml}
            <div class="wb-toolbar">
                <span class="small fw-semibold"><i class="bi bi-hdd-network me-1 text-primary"></i>${esc(sw.name)}</span>
                <div class="form-check form-switch m-0 ms-auto">
                    <input class="form-check-input" type="checkbox" role="switch" id="swQuickVlan-${esc(swKey)}" ${sw.vlanEnabled ? 'checked' : ''}>
                    <label class="form-check-label small" for="swQuickVlan-${esc(swKey)}">VLAN Filtering</label>
                </div>
            </div>
            <div class="wb-table-wrap flex-grow-1 overflow-auto">
                <table class="table table-sm table-hover wb-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Port</th>
                            <th class="text-center">On</th>
                            <th>Mode</th>
                            <th>VLAN ID</th>
                            <th>Comment</th>
                        </tr>
                    </thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
            </div>
            <div class="px-2 py-1 border-top bg-light d-flex justify-content-between align-items-center small text-muted" style="font-size:0.74rem;">
                <span><span class="wb-port-dot dot-green me-1"></span>Link Up &nbsp; <span class="wb-port-dot dot-yellow me-1"></span>Standby &nbsp; <span class="wb-port-dot me-1"></span>Disabled</span>
                <button type="button" class="btn btn-primary btn-sm py-0 px-2" id="btnSaveSwPorts-${esc(swKey)}"><i class="bi bi-check2 me-1"></i>Terapkan Port</button>
            </div>
        `;

        bodyEl.querySelectorAll('[data-sw-tab]').forEach((b) => {
            b.addEventListener('click', () => {
                win.subtab = b.dataset.swTab;
                renderWindowContent(key);
            });
        });

        bodyEl.querySelector(`#swQuickVlan-${CSS.escape(swKey)}`)?.addEventListener('change', (e) => {
            sw.vlanEnabled = e.target.checked;
            refreshAllOpenWindows();
            showToast(`VLAN Filtering ${sw.name} ${sw.vlanEnabled ? 'diaktifkan' : 'dinonaktifkan'}.`);
        });

        bodyEl.querySelector(`#btnSaveSwPorts-${CSS.escape(swKey)}`)?.addEventListener('click', () => {
            sw.ports.forEach((p, idx) => {
                const en = bodyEl.querySelector(`[data-sw-port-enabled="${idx}"]`);
                const md = bodyEl.querySelector(`[data-sw-port-mode="${idx}"]`);
                const vl = bodyEl.querySelector(`[data-sw-port-vlan="${idx}"]`);
                const cm = bodyEl.querySelector(`[data-sw-port-comment="${idx}"]`);
                p.enabled = en ? en.checked : p.enabled;
                p.mode = md?.value === 'trunk' ? 'trunk' : 'access';
                p.vlanId = Math.min(4094, Math.max(1, Number(vl?.value) || 1));
                p.comment = (cm?.value || '').trim();
            });
            refreshAllOpenWindows();
            showToast(`Konfigurasi port ${sw.name} disimpan.`);
        });
    }

    // -------------------------------------------------------------------------
    // Access Point (AP) Configuration Panel
    // -------------------------------------------------------------------------
    function renderApClient(bodyEl, key, apKey) {
        const win = openWindows.get(key);
        const ap = state.topology.aps?.[apKey];
        if (!ap) {
            bodyEl.innerHTML = '<div class="p-3 text-muted small">Data Access Point tidak ditemukan.</div>';
            return;
        }
        const tab = win.subtab || 'wireless';
        const attachedLinks = (state.topology.links || []).filter((l) => l.from === apKey || l.to === apKey);
        const uplinkActive = attachedLinks.some((l) => l.connected);

        const subtabsHtml = `
            <div class="wb-subtabs">
                <button type="button" class="wb-subtab-btn ${tab === 'wireless' ? 'active' : ''}" data-ap-tab="wireless"><i class="bi bi-wifi me-1"></i>Wireless / Wi-Fi</button>
                <button type="button" class="wb-subtab-btn ${tab === 'network' ? 'active' : ''}" data-ap-tab="network"><i class="bi bi-diagram-2 me-1"></i>Jaringan / IP</button>
            </div>
        `;

        if (tab === 'network') {
            bodyEl.innerHTML = `
                ${subtabsHtml}
                <div class="p-3 overflow-auto flex-grow-1">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <div>
                            <div class="fw-bold small">${esc(ap.name)}</div>
                            <div class="text-muted" style="font-size:0.75rem;">Uplink Kabel: ${uplinkActive ? '<span class="text-success fw-semibold">Connected</span>' : '<span class="text-danger fw-semibold">Disconnected</span>'}</div>
                        </div>
                        <span class="badge ${ap.enabled ? 'bg-success' : 'bg-danger'}">${ap.enabled ? 'Radio ON' : 'Radio OFF'}</span>
                    </div>
                    <form id="apNetForm-${esc(apKey)}" class="row g-2">
                        <div class="col-12 mb-1">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="ipMode" id="apDhcp-${esc(apKey)}" value="dhcp" ${ap.ipMode === 'dhcp' ? 'checked' : ''}>
                                <label class="form-check-label small fw-semibold" for="apDhcp-${esc(apKey)}">DHCP Client</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="ipMode" id="apStatic-${esc(apKey)}" value="static" ${ap.ipMode === 'static' ? 'checked' : ''}>
                                <label class="form-check-label small fw-semibold" for="apStatic-${esc(apKey)}">Static IP</label>
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">IP Address Management</label>
                            <input type="text" name="ip" class="form-control form-control-sm font-monospace" value="${esc(ap.ip)}" placeholder="192.168.10.254" ${ap.ipMode === 'dhcp' ? 'disabled' : ''}>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Subnet Mask</label>
                            <input type="text" name="mask" class="form-control form-control-sm font-monospace" value="${esc(ap.mask || '255.255.255.0')}" ${ap.ipMode === 'dhcp' ? 'disabled' : ''}>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Default Gateway</label>
                            <input type="text" name="gateway" class="form-control form-control-sm font-monospace" value="${esc(ap.gateway)}" placeholder="192.168.10.1" ${ap.ipMode === 'dhcp' ? 'disabled' : ''}>
                        </div>
                        <div class="col-12 pt-2">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Simpan Jaringan AP</button>
                        </div>
                    </form>
                </div>
            `;

            bodyEl.querySelectorAll('[data-ap-tab]').forEach((b) => {
                b.addEventListener('click', () => {
                    win.subtab = b.dataset.apTab;
                    renderWindowContent(key);
                });
            });

            bodyEl.querySelectorAll('input[name="ipMode"]').forEach((radio) => {
                radio.addEventListener('change', () => {
                    ap.ipMode = radio.value;
                    renderWindowContent(key);
                });
            });

            bodyEl.querySelector(`#apNetForm-${CSS.escape(apKey)}`)?.addEventListener('submit', (e) => {
                e.preventDefault();
                const fd = Object.fromEntries(new FormData(e.target).entries());
                if (ap.ipMode === 'static' && fd.ip && ipToInt(fd.ip) === null) {
                    showToast('Format IP Address AP tidak valid.', 'error');
                    return;
                }
                if (ap.ipMode === 'static') {
                    ap.ip = (fd.ip || '').trim();
                    ap.mask = (fd.mask || '').trim() || '255.255.255.0';
                    ap.gateway = (fd.gateway || '').trim();
                }
                refreshAllOpenWindows();
                showToast(`Pengaturan jaringan ${ap.name} disimpan.`);
            });
            return;
        }

        const channels24 = [1, 6, 11];
        const channels5 = [36, 40, 44, 48, 149, 153, 157, 161];
        const channelList = ap.band === '5ghz' ? channels5 : channels24;
        const channelOpts = channelList.map((ch) => `<option value="${ch}" ${Number(ap.channel) === ch ? 'selected' : ''}>Channel ${ch}</option>`).join('');

        bodyEl.innerHTML = `
            ${subtabsHtml}
            <div class="p-3 overflow-auto flex-grow-1">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <div>
                        <div class="fw-bold small">${esc(ap.name)}</div>
                        <div class="text-muted" style="font-size:0.75rem;">SSID Aktif: <strong class="text-dark">${esc(ap.ssid)}</strong> &bull; ${esc(ap.band === '5ghz' ? '5 GHz' : '2.4 GHz')}</div>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="apRadioToggle-${esc(apKey)}" ${ap.enabled ? 'checked' : ''}>
                        <label class="form-check-label small fw-semibold" for="apRadioToggle-${esc(apKey)}">${ap.enabled ? 'ON' : 'OFF'}</label>
                    </div>
                </div>
                <form id="apWifiForm-${esc(apKey)}" class="row g-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Nama Perangkat</label>
                        <input type="text" name="name" class="form-control form-control-sm" value="${esc(ap.name)}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Mode Operasi</label>
                        <select name="mode" class="form-select form-select-sm">
                            <option value="ap_bridge" ${ap.mode === 'ap_bridge' ? 'selected' : ''}>AP Bridge</option>
                            <option value="repeater" ${ap.mode === 'repeater' ? 'selected' : ''}>Repeater / WDS</option>
                            <option value="router" ${ap.mode === 'router' ? 'selected' : ''}>Wireless Router</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold mb-1">SSID (Nama Wi-Fi)</label>
                        <input type="text" name="ssid" class="form-control form-control-sm font-monospace" value="${esc(ap.ssid)}" required maxlength="32">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Frekuensi (Band)</label>
                        <select name="band" class="form-select form-select-sm" id="apBandSel-${esc(apKey)}">
                            <option value="2.4ghz" ${ap.band === '2.4ghz' ? 'selected' : ''}>2.4 GHz (802.11b/g/n)</option>
                            <option value="5ghz" ${ap.band === '5ghz' ? 'selected' : ''}>5 GHz (802.11a/n/ac)</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Channel</label>
                        <select name="channel" class="form-select form-select-sm">${channelOpts}</select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Keamanan</label>
                        <select name="security" class="form-select form-select-sm" id="apSecSel-${esc(apKey)}">
                            <option value="wpa2-psk" ${ap.security === 'wpa2-psk' ? 'selected' : ''}>WPA2-PSK (AES)</option>
                            <option value="open" ${ap.security === 'open' ? 'selected' : ''}>Open (Tanpa Password)</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Password Wi-Fi</label>
                        <div class="input-group input-group-sm">
                            <input type="password" name="password" id="apPwdIn-${esc(apKey)}" class="form-control font-monospace" value="${esc(ap.password)}" placeholder="Min. 8 karakter" ${ap.security === 'open' ? 'disabled' : ''}>
                            <button type="button" class="btn btn-outline-secondary" id="apPwdEye-${esc(apKey)}" title="Tampilkan/Sembunyikan" ${ap.security === 'open' ? 'disabled' : ''}><i class="bi bi-eye"></i></button>
                        </div>
                    </div>
                    <div class="col-12 pt-2 d-flex gap-2">
                        <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check2 me-1"></i>Simpan Konfigurasi Wi-Fi</button>
                    </div>
                </form>
            </div>
        `;

        bodyEl.querySelectorAll('[data-ap-tab]').forEach((b) => {
            b.addEventListener('click', () => {
                win.subtab = b.dataset.apTab;
                renderWindowContent(key);
            });
        });

        bodyEl.querySelector(`#apRadioToggle-${CSS.escape(apKey)}`)?.addEventListener('change', (e) => {
            ap.enabled = e.target.checked;
            syncAllPcDhcp();
            refreshAllOpenWindows();
            showToast(`Radio Wi-Fi ${ap.name} ${ap.enabled ? 'dinyalakan' : 'dimatikan'}.`, ap.enabled ? 'success' : 'warning');
        });

        bodyEl.querySelector(`#apBandSel-${CSS.escape(apKey)}`)?.addEventListener('change', (e) => {
            ap.band = e.target.value;
            ap.channel = ap.band === '5ghz' ? 36 : 6;
            renderWindowContent(key);
        });

        bodyEl.querySelector(`#apSecSel-${CSS.escape(apKey)}`)?.addEventListener('change', (e) => {
            ap.security = e.target.value;
            renderWindowContent(key);
        });

        bodyEl.querySelector(`#apPwdEye-${CSS.escape(apKey)}`)?.addEventListener('click', (e) => {
            const input = bodyEl.querySelector(`#apPwdIn-${CSS.escape(apKey)}`);
            if (!input) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            e.currentTarget.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
        });

        bodyEl.querySelector(`#apWifiForm-${CSS.escape(apKey)}`)?.addEventListener('submit', (e) => {
            e.preventDefault();
            const fd = Object.fromEntries(new FormData(e.target).entries());
            const ssid = String(fd.ssid || '').trim();
            if (!ssid) {
                showToast('SSID Wi-Fi tidak boleh kosong.', 'error');
                return;
            }
            if (ap.security === 'wpa2-psk' && String(fd.password || '').length < 8) {
                showToast('Password WPA2-PSK minimal 8 karakter.', 'error');
                return;
            }
            ap.name = String(fd.name || '').trim() || ap.name;
            ap.mode = fd.mode || 'ap_bridge';
            ap.ssid = ssid;
            ap.band = fd.band === '5ghz' ? '5ghz' : '2.4ghz';
            ap.channel = Number(fd.channel) || (ap.band === '5ghz' ? 36 : 6);
            if (ap.security === 'wpa2-psk') {
                ap.password = String(fd.password || '');
            }
            if (WINDOW_DEFS[key]) {
                WINDOW_DEFS[key].title = `AP: ${ap.name}`;
                const titleEl = win.el.querySelector('.wb-win-title span');
                if (titleEl) titleEl.textContent = WINDOW_DEFS[key].title;
            }
            refreshAllOpenWindows();
            showToast(`Konfigurasi Wi-Fi ${ap.name} (SSID: ${ap.ssid}) disimpan.`);
        });
    }

    // -------------------------------------------------------------------------
    // Sidebar Events & Initial Windows
    // -------------------------------------------------------------------------
    document.querySelectorAll('[data-winbox-open]').forEach((btn) => {
        btn.addEventListener('click', () => openWindow(btn.dataset.winboxOpen));
    });

    document.getElementById('btn-toggle-sidebar')?.addEventListener('click', () => {
        document.getElementById('desktopSidebar')?.classList.toggle('collapsed');
    });

    // Open initial helpful windows on desktop, or Topology on mobile
    if (window.innerWidth >= 992) {
        openWindow('topology');
    } else {
        openWindow('topology');
    }
})();
