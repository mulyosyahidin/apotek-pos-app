#!/bin/sh
# Copy the public/ files of this image into the shared public volume.
#
# public/ is a named volume (shared with the nginx container). Docker only fills
# a named volume from the image when the volume is first created, so without
# this every deploy kept serving the old Vite build and manifest.
set -eu

src=/var/www/public-dist
dest=/var/www/html/public

if [ ! -d "$src" ]; then
  echo "sync-public: $src not found, skipping." >&2
  exit 0
fi

# Everything except build/: overwrite in place. Keeps public/storage, the
# symlink created by `php artisan storage:link`.
(cd "$src" && tar --exclude=./build -cf - .) | (cd "$dest" && tar -xpf -)

# build/ holds hashed Vite assets: swap the whole directory so stale bundles
# are removed and the manifest never points at missing files.
if [ -d "$src/build" ]; then
  rm -rf "$dest/build.new"
  cp -a "$src/build" "$dest/build.new"
  rm -rf "$dest/build.old"
  if [ -d "$dest/build" ]; then
    mv "$dest/build" "$dest/build.old"
  fi
  mv "$dest/build.new" "$dest/build"
  rm -rf "$dest/build.old"
fi

echo "sync-public: public assets synced from the image."
