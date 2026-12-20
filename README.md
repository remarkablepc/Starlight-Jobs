# Starlight Jobs

> **Download:** [starlight-jobs.zip](https://github.com/remarkablepc/Starlight-Jobs/releases/latest/download/starlight-jobs.zip)  
> *Install using the `starlight-jobs.zip` release asset rather than GitHub's "Code -> Download ZIP" button, which extracts into `Starlight-Jobs-main` instead of `starlight-jobs`.*

**Starlight Jobs** (**Star** for 1-click `★` featured/pinned jobs + **Light** for fast, uncluttered performance) is a lightweight WordPress job board plugin (`starlight-jobs/`).

## Build & Quality Gates

Run a dry-run lint + test check (PHP lint, JS syntax check, and PHP unit tests):

```powershell
powershell -NoProfile -File build.ps1 -DryRun
```

Build a release zip in `dist/starlight-jobs.zip` with a patch version bump:

```powershell
powershell -NoProfile -File build.ps1 -BumpPatch -NoCommit
```

## Installation

1. Download `starlight-jobs.zip` from the latest [GitHub Release](https://github.com/remarkablepc/Starlight-Jobs/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the zip, and activate **Starlight Jobs**.
3. Future updates are delivered directly inside WordPress via the built-in GitHub Releases updater.

## Support Development

If Starlight Jobs saves you time, consider supporting ongoing maintenance:

- [Sponsor on GitHub](https://github.com/sponsors/remarkablepc?utm_source=starlight-jobs&utm_medium=readme&utm_campaign=sponsor)
- [Donate via PayPal / Venmo](https://www.paypal.com/ncp/payment/EKH76RTYHH24S?utm_source=starlight-jobs&utm_medium=readme&utm_campaign=donate)

## License

Licensed under the [GPL-2.0-or-later](LICENSE) license.
