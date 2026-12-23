#!/usr/bin/env bash
# The PHP 8.1 package used for PrestaShop 8 has no gd extension, and PrestaShop needs it to resize
# photos. Compiles only that extension from the official PHP source. Called by setup.sh.
# Needs gcc, make, python3 with pip. Usage: build-gd.sh <directory with php/> <target gd.so>
set -euo pipefail
R=$1; TARGET=$2
B=$R/tmp/gd; mkdir -p "$B"; cd "$B"
VERSION=$(LD_LIBRARY_PATH=$R/php/native/lib "$R/php/native/php/php" -n -r 'echo PHP_VERSION;')
[[ $VERSION == 8.1.29 ]] || { echo "Update the PHP source commit in build-gd.sh for $VERSION"; exit 1; }
source_of() { mkdir -p "$1"; curl -fsSL "https://codeload.github.com/$2/tar.gz/refs/tags/$3" | tar xz -C "$1" --strip 1; }
source_of zlib madler/zlib v1.3.1
source_of png pnggroup/libpng v1.6.44
source_of jpeg libjpeg-turbo/libjpeg-turbo 3.0.4
source_of webp webmproject/libwebp v1.4.0
mkdir php; curl -fsSL -H 'Accept: application/vnd.github.raw' \
  "https://api.github.com/repos/php/web-php-distributions/contents/php-$VERSION.tar.gz?ref=009ae8cdbad8ac3513d587eb939296e5621c1398" | tar xz -C php --strip 1
python3 -m pip install -q --target "$B/cmake" cmake
export PYTHONPATH=$B/cmake CFLAGS='-O2 -fPIC' P=$B/out
cmake=(python3 "$B/cmake/bin/cmake")
(cd zlib && ./configure --static --prefix="$P" && make -j"$(nproc)" install)
(cd png && CPPFLAGS="-I$P/include" LDFLAGS="-L$P/lib" ./configure --disable-shared --prefix="$P" && make -j"$(nproc)" install)
for lib in jpeg webp; do
  "${cmake[@]}" -S $lib -B $lib/b -DCMAKE_BUILD_TYPE=Release -DCMAKE_INSTALL_PREFIX="$P" -DCMAKE_INSTALL_LIBDIR=lib \
    -DCMAKE_POSITION_INDEPENDENT_CODE=ON -DBUILD_SHARED_LIBS=OFF -DENABLE_SHARED=OFF -DWITH_SIMD=OFF \
    -DWEBP_BUILD_{ANIM_UTILS,CWEBP,DWEBP,GIF2WEBP,IMG2WEBP,VWEBP,WEBPINFO,WEBPMUX,EXTRAS}=OFF
  "${cmake[@]}" --build $lib/b -j"$(nproc)" --target install
done
cd php
Z="-I$P/include" L="-L$P/lib"
ZLIB_CFLAGS=$Z ZLIB_LIBS="$L -lz" PNG_CFLAGS=$Z PNG_LIBS="$L -lpng16 -lz -lm" JPEG_CFLAGS=$Z JPEG_LIBS="$L -ljpeg" \
  WEBP_CFLAGS=$Z WEBP_LIBS="$L -lwebp -lsharpyuv -lm -lpthread" PKG_CONFIG=true \
  ./configure --disable-all --enable-gd=shared --with-jpeg --with-webp
make -j"$(nproc)" ext/gd/gd.la
cp "$(find . -name gd.so | head -1)" "$TARGET"
cd "$R"; rm -rf "$B"
