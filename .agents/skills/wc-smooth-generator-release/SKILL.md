---
name: wc-smooth-generator-release
description: Release process for WooCommerce Smooth Generator (changelog, version bump, build, GitHub release). Use when asked to prepare, build, or publish a new version of the plugin.
---

# Release process

Get the new version number from the user before starting. Replace `x.x.x` below.

## 1. Release branch

```bash
git fetch origin trunk --tags
git checkout -b release-x.x.x origin/trunk
```

## 2. Changelog

List what merged since the last release (`gh release view --json tagName --jq .tagName` prints its tag):

```bash
git log --oneline <last-tag>..origin/trunk
```

Add an entry at the top of `changelog.txt`, right under `*** Changelog ***`, built from the "Changelog entry" section of each merged PR:

```
YYYY-MM-DD - version x.x.x
* Add - New feature.
* Tweak - Change to existing behavior.
* Fix - Bug fix.
* Dev - Developer-facing change.
```

## 3. Version bump

- `wc-smooth-generator.php`: the `Version:` header. Update `Tested up to:` and `WC tested up to:` if newer WordPress or WooCommerce versions have been tested, and keep the WordPress version in the `README.md` Requirements list in line.
- `package.json` and `package-lock.json`: `npm version x.x.x --no-git-tag-version` updates both.

Commit as "Prepare release x.x.x" and push the branch.

## 4. Build and test the zip

`composer archive` packs the working directory, so untracked files would ship. Check that `git status --short` prints nothing, then:

```bash
npm run build
```

This creates `wc-smooth-generator.zip` in the project root with a top-level `wc-smooth-generator/` folder and production dependencies only. The contents follow the `archive.exclude` list in `composer.json`.

Install the zip on a test site and check:

- The Plugins screen shows version x.x.x.
- `wp wc generate products 5` and `wp wc generate orders 5` succeed with no PHP errors in the debug log.

Then restore dev dependencies and the pre-commit hook:

```bash
npm run setup
```

## 5. Pull request

Open a PR from `release-x.x.x` to `trunk` titled "Release x.x.x" with the new changelog entry in the description. Wait for review and merge.

## 6. GitHub release

Publish only after the release PR is merged, so the tag includes the version bump. Confirm with the user before publishing.

```bash
gh release create x.x.x wc-smooth-generator.zip --target trunk --title "Version x.x.x" --generate-notes
```

Earlier releases follow the same shape: tag `x.x.x` (no `v` prefix), title "Version x.x.x", and `wc-smooth-generator.zip` attached. Attach a zip built from the merged `trunk` commit: repeat step 4 there if anything changed after the tested build.

## Checklist

- [ ] `changelog.txt` entry added with the release date
- [ ] Version matches in `wc-smooth-generator.php`, `package.json`, and `package-lock.json`
- [ ] Zip built from the release commit and tested on a site
- [ ] `npm run setup` run again after the build
- [ ] Release PR merged before the tag and GitHub release were created
- [ ] Release has `wc-smooth-generator.zip` attached
