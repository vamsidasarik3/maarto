#!/bin/bash

PORT=${1:-8000}

echo "Starting Cloudflare Tunnel..."
./cw.exe tunnel --url http://abhi.vkrishna.in:8084/