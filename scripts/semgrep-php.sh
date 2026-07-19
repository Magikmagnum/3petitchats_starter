#!/bin/bash
set -e

echo "=== Semgrep PHP scan ==="
semgrep --config ../.semgrep.yml php/src/ --error
