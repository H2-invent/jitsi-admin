## #ddev-generated
## You can copy this Dockerfile.example to Dockerfile to add configuration
## or packages or anything else to your webimage
## These additions will be appended last to DDEV's own Dockerfile
# RUN echo "Built on $(date)" > /build-date.txt

RUN apt update && apt install ffmpeg -y

# Headless browser dependencies for the Cypress end-to-end suite: Cypress ships
# its own Electron browser, which needs Xvfb plus the usual Electron/Chromium
# shared libraries (see `npm run test:e2e`).
RUN apt update && apt install -y --no-install-recommends \
    xvfb \
    libgtk2.0-0t64 \
    libgtk-3-0t64 \
    libgbm1 \
    libnotify4 \
    libnss3 \
    libxss1 \
    libxtst6 \
    libatspi2.0-0t64 \
    libsecret-1-0 \
    xdg-utils
