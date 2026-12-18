#!/bin/sh
set -eu

cd /var/www/html

if [ ! -d node_modules/vite ]; then
    npm ci
fi

cleanup() {
    rm -f public/hot
}

trap cleanup EXIT INT TERM
npm run dev
