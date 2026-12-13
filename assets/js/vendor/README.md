# QR browser bundles

These files are minified from the pinned npm packages in the repository root:

- `jsQR.js` — [jsQR 1.4.0](https://github.com/cozmo/jsQR), Apache-2.0
- `qrcode.js` — [qrcode 1.5.4](https://github.com/soldair/node-qrcode), MIT

Rebuild both files from the project root with `npm run build:qr`. Keep package versions pinned in `package.json` and `package-lock.json` so generated output stays reproducible.
