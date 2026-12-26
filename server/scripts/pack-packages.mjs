/**
 * Copy packages/php into suitecrm7 and suitecrm8, then rebuild both zips.
 * Source of truth is packages/php. Run this after any package PHP change.
 */
import { cpSync, mkdirSync, rmSync, existsSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { execSync } from "node:child_process";

const root = join(dirname(fileURLToPath(import.meta.url)), "..", "..");
const php = join(root, "packages", "php");

for (const series of ["suitecrm7", "suitecrm8"]) {
  const pkg = join(root, "packages", series);
  const files = join(pkg, "Files", "custom");
  const scripts = join(pkg, "scripts");
  rmSync(join(pkg, "Files"), { recursive: true, force: true });
  rmSync(scripts, { recursive: true, force: true });
  mkdirSync(join(files, "suitecrm_mcp"), { recursive: true });
  mkdirSync(scripts, { recursive: true });
  for (const name of ["bootstrap.php", "query.php", "jobs.php", "admin.php", "pdf.php", "mail.php", "files.php", "ops.php", "more.php", "dispatch.php", "routes.php", "flags.json"]) {
    cpSync(join(php, name), join(files, "suitecrm_mcp", name));
  }
  for (const name of ["post_execute.php", "pre_uninstall.php", "wire-routes.php"]) {
    cpSync(join(php, name), join(scripts, name));
  }
  const zip = join(root, "packages", `${series}.zip`);
  if (existsSync(zip)) rmSync(zip);
  execSync(`powershell -NoProfile -Command "Compress-Archive -Path '${pkg}\\manifest.php','${pkg}\\Files','${pkg}\\scripts' -DestinationPath '${zip}'"`, { stdio: "inherit" });
  console.error(`packed ${zip}`);
}
