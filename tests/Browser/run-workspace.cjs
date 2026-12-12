const fs = require("node:fs");
const path = require("node:path");
const os = require("node:os");
const cp = require("node:child_process");
const repo = path.resolve(__dirname, "../..");

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
function checked(command, args, env) {
    const result = cp.spawnSync(command, args, {
        cwd: repo,
        env,
        encoding: "utf8",
        windowsHide: true,
        maxBuffer: 16 * 1024 * 1024,
    });
    if (result.status !== 0)
        throw Error(
            (result.stdout || "").slice(-6000) +
                (result.stderr || "").slice(-3000),
        );
    return result.stdout;
}
module.exports.run = async function (options) {
    const root = fs.mkdtempSync(
        path.join(os.tmpdir(), "office-" + options.name + "-browser-"),
    );
    let server;
    try {
        if (!fs.existsSync(path.join(repo, "public/build/manifest.json")))
            throw Error("Run npm run build before browser checks.");
        server = cp.spawn(
            process.execPath,
            [path.join(__dirname, "sales-fixture-server.cjs"), root],
            { cwd: repo, windowsHide: true, stdio: "ignore" },
        );
        const originFile = path.join(root, "origin.txt");
        for (let i = 0; i < 100 && !fs.existsSync(originFile); i++)
            await wait(100);
        if (!fs.existsSync(originFile))
            throw Error("Local fixture server failed to start.");
        const origin = fs.readFileSync(originFile, "utf8").trim();
        const env = {
            ...process.env,
            [options.dirVariable]: root,
            [options.originVariable]: origin,
        };
        console.log(
            "Generating synthetic pages using guarded SQL Server tests…",
        );
        console.log(
            checked(
                process.env.PHP_BINARY || "php",
                [
                    "-d",
                    "memory_limit=512M",
                    "vendor/bin/phpunit",
                    options.suite,
                ],
                env,
            ).trim(),
        );
        const phpQuote = (value) =>
            "'" + value.replaceAll("\\", "/").replaceAll("'", "\\'") + "'";
        const generator = path.join(root, "generate-routes.php");
        const php = `<?php
require ${phpQuote(path.join(repo, "vendor/autoload.php"))};
$app=require ${phpQuote(path.join(repo, "bootstrap/app.php"))};
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
Illuminate\\Support\\Facades\\URL::forceRootUrl(${phpQuote(origin)});
Tighten\\Ziggy\\BladeRouteGenerator::$generated=false;
file_put_contents(${phpQuote(path.join(root, "ziggy-script.html"))},(new Tighten\\Ziggy\\BladeRouteGenerator)->generate());
`;
        fs.writeFileSync(generator, php);
        checked(process.env.PHP_BINARY || "php", [generator], env);
        console.log(
            checked(
                process.execPath,
                [path.join(__dirname, options.checker), root],
                env,
            ).trim(),
        );
        console.log(
            "PASS " +
                options.name +
                " workspace browser checks. Synthetic evidence: " +
                root,
        );
    } catch (error) {
        console.error(error.message);
        console.error("Synthetic evidence: " + root);
        process.exitCode = 1;
    } finally {
        server?.kill();
    }
};
