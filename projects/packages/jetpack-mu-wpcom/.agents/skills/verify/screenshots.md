# Screenshot evidence

Capture the state that demonstrates the change: an open dialog, affected editor block, error notice, or updated setting. Choose shots from the diff; ask only when the expected state is unclear. Use a dedicated test account and synthetic content for public PR images.

## Capture

- Save PNGs outside the repository in a temporary directory as `before-<state>-<site-type>.png` and `after-<state>-<site-type>.png`.
- Start with a 1440×1000 viewport; add 390×844 for responsive changes. Match viewport, crop, scroll position, theme, flags, role, and test data on both sides.
- Wait for the affected state to finish loading. Crop to the component when surrounding layout is irrelevant. Use after-only evidence for new screens without a meaningful baseline.
- Use the browser tool's screenshot capability and inspect every image with an image viewer before delivering it. A screenshot command succeeding is not visual verification.

## Baseline

Prefer a known baseline on a separate test target or isolated worktree/runtime at the agreed base commit. Record the revision. Production can provide read-only evidence if its feature configuration matches; label it as deployed production rather than claiming it is the branch's merge base.

Do not stage unrelated files, create temporary commits of the user's work, reset their branch, or switch a dirty checkout to capture before shots. Seed a baseline worktree's Docker environment before starting containers; verify its mounts and package build separately. Before and after must not accidentally share a mutable package copy or database when a test changes data.

## Inspect and deliver

Retake images with loading placeholders, obscuring overlays, mismatched states, or unrelated layout differences. Check for private hostnames, names/emails/avatars, private content, tokens, and sandbox banners. Prefer recapturing with synthetic data and a tighter crop to obscuring evidence afterwards.

Deliver local paths and a short description of demonstrated behavior. If PR publication is authorized, place evidence in the existing template's `## Testing instructions` section and preserve its other metadata. Verification alone does not authorize uploading images or posting comments.

Prepare before/after tables with descriptive alt text. Published PRs need actual attachment URLs, not local paths. If no supported upload route exists, provide files for manual attachment. Never commit screenshots solely to host them, or post and delete comments to obtain attachment URLs.
