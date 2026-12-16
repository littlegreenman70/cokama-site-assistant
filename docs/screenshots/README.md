# Screenshots

The nightly review runs `node tests/e2e/capture-screenshots.js` after the Playwright login state exists. It writes:

1. `01-security-tab.png` - Security tab with the three cards and the disclaimer.
2. `02-malware-report.png` - a finished Malware check report with safe demo findings.
3. `03-settings-usage.png` - Settings tab with provider status and the monthly usage bar.
4. `04-print-view.png` - print view with the disclaimer at the top and foot.

The capture script seeds fixed demo findings and never uses real administrator names or email addresses.
