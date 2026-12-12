const fs = require("fs"),
    path = require("path"),
    cp = require("child_process");
const root = process.argv[2];
if (!root) throw Error("A generated fixture directory is required");
const origin = fs.readFileSync(path.join(root, "origin.txt"), "utf8").trim();
const profile = path.join(root, "chrome-" + Date.now());
fs.mkdirSync(profile);
const child = cp.spawn(
    process.env.SALES_TEST_BROWSER ||
        "C:/Program Files/Google/Chrome/Application/chrome.exe",
    [
        "--headless=new",
        "--disable-gpu",
        "--no-first-run",
        "--remote-debugging-port=0",
        "--user-data-dir=" + profile,
        "about:blank",
    ],
    { windowsHide: true, stdio: "ignore" },
);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
(async () => {
    let socket;
    try {
        const file = path.join(profile, "DevToolsActivePort");
        for (let i = 0; i < 150 && !fs.existsSync(file); i++) await sleep(100);
        if (!fs.existsSync(file))
            throw Error("Isolated Chrome did not expose its debugging port");
        const port = fs.readFileSync(file, "utf8").split(/\r?\n/)[0];
        const target = await (
            await fetch("http://127.0.0.1:" + port + "/json/new?about:blank", {
                method: "PUT",
            })
        ).json();
        socket = new WebSocket(target.webSocketDebuggerUrl);
        await new Promise((ok, no) => {
            socket.onopen = ok;
            socket.onerror = no;
        });
        let id = 0;
        const pending = new Map(),
            errors = [];
        socket.onmessage = (e) => {
            const m = JSON.parse(e.data);
            if (m.id) {
                const p = pending.get(m.id);
                pending.delete(m.id);
                if (m.error) p.reject(Error(m.error.message));
                else p.resolve(m.result);
            } else if (
                m.method === "Network.responseReceived" &&
                m.params.response.status >= 400
            )
                console.error(
                    "HTTP " +
                        m.params.response.status +
                        " " +
                        m.params.response.url,
                );
            else if (m.method === "Network.loadingFailed")
                console.error("NETWORK " + JSON.stringify(m.params));
            else if (
                m.method === "Runtime.consoleAPICalled" &&
                m.params.type === "error"
            )
                (errors.push("Vue console error"),
                    console.error("CONSOLE " + JSON.stringify(m.params.args)));
            else if (m.method === "Runtime.exceptionThrown")
                (console.error(JSON.stringify(m.params.exceptionDetails)),
                    errors.push(
                        m.params.exceptionDetails.text +
                            ": " +
                            (m.params.exceptionDetails.exception?.description ??
                                ""),
                    ));
        };
        const send = (method, params = {}) =>
            new Promise((resolve, reject) => {
                const n = ++id;
                pending.set(n, { resolve, reject });
                socket.send(JSON.stringify({ id: n, method, params }));
            });
        const evaluate = async (expression) => {
            const r = await send("Runtime.evaluate", {
                expression,
                returnByValue: true,
                awaitPromise: true,
            });
            if (r.exceptionDetails) throw Error(r.exceptionDetails.text);
            return r.result.value;
        };
        await send("Page.enable");
        await send("Network.enable");
        await send("Runtime.enable");
        const results = [];
        async function page(url, width, name) {
            await send("Emulation.setDeviceMetricsOverride", {
                width,
                height: 1000,
                deviceScaleFactor: 1,
                mobile: false,
            });
            await send("Page.navigate", { url: origin + url });
            let ready = false;
            for (let i = 0; i < 100; i++) {
                await sleep(100);
                if (
                    await evaluate(
                        'Boolean(document.querySelector("#main-content"))',
                    )
                ) {
                    ready = true;
                    break;
                }
            }
            if (!ready)
                throw Error(
                    "Page did not render " +
                        url +
                        " " +
                        (await evaluate(
                            "document.documentElement.outerHTML.slice(-1200)",
                        )),
                );
            await evaluate("document.fonts.ready.then(()=>true)");
            await sleep(200);
            const metrics = await evaluate(
                '({width:innerWidth,scroll:document.documentElement.scrollWidth,main:document.querySelector("#main-content").getBoundingClientRect().right,sidebar:document.querySelector("aside[aria-label=\\"ناوبری دسکتاپ\\"]").getBoundingClientRect().left})',
            );
            if (metrics.scroll > width)
                throw Error("Overflow " + url + ": " + JSON.stringify(metrics));
            const shot = await send("Page.captureScreenshot", {
                format: "png",
                captureBeyondViewport: false,
            });
            fs.writeFileSync(
                path.join(root, name + ".png"),
                Buffer.from(shot.data, "base64"),
            );
            results.push({ url, ...metrics });
        }
        await page("/planning", 1440, "calendar-desktop");
        await page("/planning", 390, "calendar-mobile");
        await page("/planning/meetings/create", 1440, "meeting-form-desktop");
        await page("/planning/meetings/create", 390, "meeting-form-mobile");
        if (
            !(await evaluate(
                `document.querySelector('#meeting-title')&&document.querySelector('#participant-search')`,
            ))
        )
            throw Error("Meeting form controls missing");
        await evaluate(
            `document.querySelector('#participant-search').value='ناشناس';document.querySelector('#participant-search').dispatchEvent(new Event('input',{bubbles:true}))`,
        );
        await sleep(100);
        if (
            !(await evaluate(
                `document.body.innerText.includes('همکاری با این نام پیدا نشد')`,
            ))
        )
            throw Error("Participant search empty state missing");
        await page("/planning/meetings/1", 1440, "meeting-show-desktop");
        await page("/planning/meetings/1", 390, "meeting-show-mobile");
        await evaluate(
            `([...document.querySelectorAll('button')].find(b=>b.innerText.trim()==='لغو جلسه')).click()`,
        );
        await sleep(350);
        if (
            !(await evaluate(
                `Boolean(document.querySelector('#cancel-reason'))`,
            ))
        )
            throw Error("Cancel confirmation missing");
        const dialogImage = await send("Page.captureScreenshot", {
            format: "png",
        });
        fs.writeFileSync(
            path.join(root, "meeting-cancel-mobile.png"),
            Buffer.from(dialogImage.data, "base64"),
        );
        await send("Input.dispatchKeyEvent", {
            type: "keyDown",
            key: "Escape",
            code: "Escape",
        });
        await send("Input.dispatchKeyEvent", {
            type: "keyUp",
            key: "Escape",
            code: "Escape",
        });
        await sleep(350);
        if (await evaluate(`Boolean(document.querySelector('#cancel-reason'))`))
            throw Error("Escape did not close confirmation");
        await page("/planning/workspace", 1440, "workspace-desktop");
        await page("/planning/workspace", 390, "workspace-mobile");
        await page("/planning/task-planning", 1440, "board-desktop");
        await page("/planning/task-planning", 390, "board-mobile");
        await page("/planning/task-planning?view=gantt", 1440, "gantt-desktop");
        await page("/planning/task-planning?view=gantt", 390, "gantt-mobile");
        await evaluate(
            `([...document.querySelectorAll('button')].find(b=>b.innerText.includes('تکرار دستورکار'))).click()`,
        );
        await sleep(350);
        if (
            !(await evaluate(
                `Boolean(document.querySelector('#recurrence-cadence'))`,
            ))
        )
            throw Error("Recurrence dialog missing");
        const recurringImage = await send("Page.captureScreenshot", {
            format: "png",
        });
        fs.writeFileSync(
            path.join(root, "recurrence-mobile.png"),
            Buffer.from(recurringImage.data, "base64"),
        );
        await page("/planning/search?q=برنامه", 1440, "search-desktop");
        await page("/planning/search?q=برنامه", 390, "search-mobile");
        if (errors.length) throw Error(errors.join("\n"));
        console.log(
            JSON.stringify({
                results,
                errors,
                confirmations: true,
                participantSearch: true,
                recurrence: true,
            }),
        );
        await send("Browser.close");
        socket.close();
    } catch (e) {
        console.error(e.message);
        process.exitCode = 1;
        socket?.close();
        child.kill();
    }
})();
