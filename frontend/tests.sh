#!/bin/bash
set -e

echo "=== Frontend Tests ==="
echo ""

echo "Running unit tests (Vitest)..."
# `vitest` defaults to watch; `--run` makes it CI-friendly.
npm run test -- --run

echo ""
echo "Running E2E tests (Playwright)..."
npm run test:e2e