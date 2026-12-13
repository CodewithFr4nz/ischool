# Mobile QR camera research for the LAN guard page

**Reviewed:** 2026-11-26  
**Site address reported:** 172.20.10.4/ischool  
**Platforms:** iOS Safari and Android Chrome

## Main finding

The guard page currently uses the browser live-camera API, getUserMedia(), to open a video stream. Browsers only expose that API to secure contexts, normally HTTPS or a loopback address such as localhost. A phone opening the XAMPP computer at http://172.20.10.4/ischool is using plain HTTP on a private LAN address, so the browser hides the camera API. The guard page then shows “Camera not available.”

On a phone, localhost means the phone itself. It does not refer to the Windows/XAMPP computer. Being on the same Wi-Fi does not make the LAN address a secure context.

This rule applies on both platforms. WebKit documents the HTTPS requirement for Safari camera access. MDN documents the shared web-platform secure-context requirement and notes that navigator.mediaDevices is unavailable to insecure pages.

## Why the GitHub photobooth can work

A frontend-only site can use a phone camera without a backend. JavaScript can ask the browser for a video stream, show it in a video element, and decode QR frames locally. The server is only needed if the site must save or submit the result.

GitHub Pages sites are normally opened at an HTTPS address such as https://account.github.io/project/. GitHub documents HTTPS support and an option to enforce HTTPS. That HTTPS origin is why getUserMedia() can work there; the fact that the page is frontend-only does not bypass or change the browser security rule.

There is another possible explanation: the photobooth may use a file input that asks the phone to take or choose a picture, then scans that image. This is a different camera flow from a continuous live preview. Without the photobooth URL or source code, its exact implementation cannot be confirmed. Comparing its full address, including http versus https, and checking whether it has a video preview or a take-photo button will distinguish the two.

## Common QR camera approaches

| Approach | What the phone does | Works at plain HTTP LAN IP? | Trade-off |
|---|---|---|---|
| Live camera stream with getUserMedia() | Opens a continuous video preview; JavaScript repeatedly scans frames | No, in regular Safari/Chrome | Fast for repeated scans, but requires HTTPS or localhost |
| File input with capture="environment" | Opens a system camera or picker and returns a still image | It does not use getUserMedia(), so the secure-context restriction for that API does not apply; mobile behavior varies | Simpler setup, but the guard may need a photo for each QR scan |
| Hosted HTTPS page | Same live stream approach, but from a trusted HTTPS origin | Yes, when the page is opened through that HTTPS address | Good live scanning; requires the PHP site to be available at that secure address |

The HTML capture attribute is a hint to the browser for a file input, not a guaranteed camera-app command. MDN marks the feature as having limited availability, and the phone may show its camera, a photo picker, or a chooser depending on browser and device. A site can decode the resulting photo in JavaScript; it does not need to upload the photo just to decode the QR.

QR libraries do not remove the secure-context requirement when they rely on getUserMedia() for live video. Replacing one live-scanning library with another would not make the current HTTP LAN origin camera-capable.

## What the current guard scanner does

In assets/js/qr-attendance.js, the guard scanner checks for navigator.mediaDevices.getUserMedia(), requests the environment-facing camera, displays the video, and scans frames with the locally loaded jsQR decoder. The live frames are processed in the browser. The scan result is then posted to the PHP attendance endpoint.

That means the current “Camera not available” message is consistent with the reported address if it is opened as http://172.20.10.4/ischool. It is an origin security issue, not a missing backend camera service or Safari-only camera setting.

## Simplest practical choices

1. **If live continuous scanning is required:** open the guard page from the school system’s normal HTTPS address. The certificate must be trusted by the phone. A GitHub Pages HTTPS page is secure because GitHub serves it with HTTPS, but it cannot directly run this PHP guard endpoint as a static page.
2. **If the guard must stay at the current LAN HTTP address:** consider adding a separate “Take photo / scan QR” mode using a file input with accept="image/*" and capture="environment". Decode the selected image locally and submit only the decoded QR text to the existing attendance endpoint. Test the exact behavior on the school’s iPhones and Android phones because capture UI support varies.
3. **If keeping the live stream on the LAN is mandatory:** browsers require a secure origin for getUserMedia(). There is no normal JavaScript or QR-library switch that makes a private HTTP IP address secure. The local certificate setup would need each phone to trust the certificate authority, which is why it is more involved.

A practical prototype for the simpler LAN flow would add the still-image option as a fallback while retaining manual check-in. It should not be described as continuous video scanning: staff may have to capture a separate image for each learner.

## Quick check on the phone

Open the page’s browser console if available, or temporarily inspect these values in the page:

    location.href
    window.isSecureContext
    typeof navigator.mediaDevices
    typeof navigator.mediaDevices?.getUserMedia

At http://172.20.10.4/ischool, expect isSecureContext to be false and getUserMedia to be undefined. On the HTTPS GitHub Pages photobooth, expect a secure context and, if it uses live video, a getUserMedia function. If the photobooth uses only photo capture, the live-camera API may not be involved.

If the guard is opened from HTTPS and the API exists but a camera request still fails, then check the site’s camera permission and the error returned by getUserMedia(). That is a separate permission/device issue from the current missing-API message.

## Sources

- [MDN: MediaDevices.getUserMedia()](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia) — secure-context requirement and behavior when the page is insecure.
- [MDN: Secure contexts](https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Secure_Contexts) — HTTPS and localhost examples; a LAN IP is not listed as a trustworthy local origin.
- [WebKit: A Closer Look Into WebRTC](https://webkit.org/blog/7763/a-closer-look-into-webrtc/) — Safari’s HTTPS requirement and camera permission behavior.
- [GitHub Docs: Securing your GitHub Pages site with HTTPS](https://docs.github.com/en/pages/getting-started-with-github-pages/securing-your-github-pages-site-with-https) — GitHub Pages HTTPS and HTTPS enforcement.
- [MDN: The capture attribute](https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Attributes/capture) — capture behavior, environment-facing camera hint, and browser support caveat.
- [MDN: input type=file](https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/input/file) — mobile file selection and camera capture behavior.


## What attendance products and apps do

- **Jibble QR kiosk:** Its documented flow runs QR Scanner Mode in the Jibble mobile app on one shared kiosk device. The kiosk shows a live camera view; each worker presents their personal QR code and the app records clock-in/out. This is close to the guard workflow, but it is a native app kiosk, not a browser page served from a private HTTP IP. [Jibble QR kiosk guide](https://www.jibble.io/help/how-to-use-jibbles-qr-code-kiosk)
- **Moodle Attendance:** Moodle can display a session QR containing a URL and attendance password. Students scan that displayed code and are taken to the page where they record their own attendance. This avoids the teacher's browser scanning every student ID, but it is a different attendance flow and needs controls against students sharing the code. [Moodle Attendance activity](https://docs.moodle.org/500/en/Attendance_module)
- **Native iOS app:** Apple's VisionKit DataScannerViewController provides live camera video, QR recognition, guidance, highlighting, and tap-to-focus. The app asks for iOS camera permission and must handle device support. [Apple VisionKit scanning guide](https://developer.apple.com/documentation/visionkit/scanning-data-with-the-camera)
- **Native Android app:** Google ML Kit scans QR codes on-device from camera frames and supports real-time scanning; it can also work offline. Google's Code Scanner delegates scanning to Google Play services for basic cases, while custom kiosk interfaces use ML Kit directly. [Google ML Kit barcode scanning](https://developers.google.com/ml-kit/vision/barcode-scanning), [Google Code Scanner](https://developers.google.com/ml-kit/vision/barcode-scanning/code-scanner)
- **PWA:** A PWA is still a website running in the browser. Installing it does not grant a special camera privilege or remove the HTTPS secure-context requirement. MDN also lists HTTPS or localhost as the normal installable-PWA serving requirement. [MDN: making PWAs installable](https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/Guides/Making_PWAs_Installable)

These examples show two common designs: a shared native-app kiosk scans each person's QR, or a student scans a session QR to self-record. The current guard page already follows the shared-scanner design at the web-code level; its blocker is the HTTP origin.

## Best fit for this project

**Recommended: keep the existing browser scanner and serve the PHP portal from one trusted HTTPS address.** This is the smallest change to the attendance flow and works with the existing iOS Safari and Android Chrome camera APIs. It avoids building and distributing separate mobile apps. Use the school's existing HTTPS host if one exists; GitHub Pages alone cannot host the PHP attendance endpoint.

If staff must use only the current http://172.20.10.4/ischool address, there is no normal web setting that gives continuous live camera access to that page. A still-photo file-input mode is the simplest low-configuration experiment, but staff may need to capture a separate image per learner and camera-picker behavior varies. If continuous scanning must remain LAN-only without trusted HTTPS, a native iOS/Android scanner app is the appropriate technical direction, but it has more build, installation, and maintenance work.

A PWA by itself is not the fix. A hosted HTTPS page also needs its attendance request endpoint available securely at the same origin (or a carefully configured secure API); moving only the scanner screen to HTTPS while leaving it to call an HTTP LAN API can introduce mixed-content, cross-origin, and local-network permission problems.

For QR attendance safety, retain the current server-side validation and duplicate-check logic. Treat scanned QR text as an identifier or credential, not as proof of identity by itself; a printed or copied personal QR can be shared. Moodle's session-code pattern and Jibble's personal-code kiosk illustrate different policies, so the school should choose whether attendance is staff-verified, student self-recorded, or both.


