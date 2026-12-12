const http = require('http'), fs = require('fs'), path = require('path');
const root = process.argv[2], assets = path.resolve(__dirname, '../../public');
if (!root)
    throw Error('A generated fixture directory is required');
const server = http.createServer((req, res) => {
    const u = new URL(req.url, 'http://127.0.0.1'), p = u.pathname;
    if (p.startsWith('/notifications')) {
        res.setHeader('content-type', 'application/json');
        return res.end(JSON.stringify({ unreadCount: 0, notifications: [] }));
    }
    if (['/build/', '/fonts/', '/images/', '/favicon'].some(x => p.startsWith(x))) {
        const f = path.resolve(assets, '.' + p);
        if (!f.startsWith(path.resolve(assets) + path.sep)) {
            res.statusCode = 404;
            return res.end();
        }
        try {
            res.setHeader('content-type', p.endsWith('.js') ? 'application/javascript' : p.endsWith('.css') ? 'text/css' : p.endsWith('.woff2') ? 'font/woff2' : 'image/svg+xml');
            return res.end(fs.readFileSync(f));
        }
        catch {
            res.statusCode = 404;
            return res.end();
        }
    }
    const fixture = u.searchParams.get('fixture');
    const allowed = ['reference-cancelled-parent', 'reference-replaced-parent', 'reference-original', 'reference-return-form', 'reference-cancellation-form', 'reference-correction-form', 'reference-draft'];
    const planningName=p==='/planning/workspace'?'planning-workspace':p==='/planning/task-planning'?'planning-tasks':p==='/planning/search'?'planning-search':p==='/planning/meetings/create'?'planning-form':/^\/planning\/meetings\/\d+$/.test(p)?'planning-show':p==='/planning'?'planning-index':null;
    const name = planningName || (fixture && allowed.includes(fixture) ? fixture : p === '/sales/reports' ? 'reports' : p === '/sales/tax' ? 'tax-invoices' : p === '/sales/settings/tax' ? 'tax-settings' : p === '/sales/settings' ? 'settings' : p === '/sales/catalog' ? 'catalog' : p === '/sales/customers/create' || /\/customers\/\d+\/edit$/.test(p) ? 'customer-form' : /\/customers\/\d+$/.test(p) ? 'customer' : p === '/sales/customers' ? 'customers' : p === '/sales/documents/create' || /\/documents\/\d+\/edit$/.test(p) ? 'document-form' : /\/documents\/\d+$/.test(p) ? 'document' : p === '/sales/documents' ? 'documents' : 'index');
    try {
        let html = fs.readFileSync(path.join(root, name + '.html'), 'utf8').replaceAll('http://localhost/build/', 'http://' + req.headers.host + '/build/');
        const script = fs.readFileSync(path.join(root, 'ziggy-script.html'), 'utf8');
        if (script && !/(?:const|var|let) Ziggy\s*=/.test(html))
            html = html.replace('<head>', () => '<head>' + script);
        html = html.replace('</head>', '<script>Ziggy.location=' + JSON.stringify({ host: req.headers.host, pathname: u.pathname, search: u.search }) + ';</script></head>');
        if (req.headers['x-inertia']) {
            const match = html.match(/data-page="([^"]+)"/);
            const value = JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&'));
            value.url = req.url;
            res.setHeader('content-type', 'application/json');
            res.setHeader('X-Inertia', 'true');
            res.setHeader('Vary', 'X-Inertia');
            return res.end(JSON.stringify(value));
        }
        res.setHeader('content-type', 'text/html;charset=utf-8');
        res.end(html);
    }
    catch {
        res.statusCode = 404;
        res.end('Synthetic fixture not ready');
    }
});
server.listen(0, '127.0.0.1', () => fs.writeFileSync(path.join(root, 'origin.txt'), 'http://127.0.0.1:' + server.address().port));
