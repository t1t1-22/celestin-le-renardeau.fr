FROM wordpress:php8.3-apache
RUN apt-get update \
 && apt-get install -y --no-install-recommends ffmpeg poppler-utils qrencode \
 && rm -rf /var/lib/apt/lists/* \
 && ffmpeg -hide_banner -encoders 2>/dev/null | grep -q libmp3lame
