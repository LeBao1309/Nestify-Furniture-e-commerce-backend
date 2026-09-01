#!/usr/bin/env bash
# =============================================================
# One-time VPS bootstrap for Nestify
# Chạy với: sudo bash scripts/setup-vps.sh
# Ubuntu 22.04 LTS
# =============================================================
set -euo pipefail

echo "=== [1/6] Update system ==="
apt-get update -y
apt-get upgrade -y

echo "=== [2/6] Install Docker Engine ==="
apt-get install -y ca-certificates curl gnupg
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg \
  | gpg --dearmor -o /etc/apt/keyrings/docker.gpg
chmod a+r /etc/apt/keyrings/docker.gpg
echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] \
  https://download.docker.com/linux/ubuntu \
  $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
  | tee /etc/apt/sources.list.d/docker.list > /dev/null
apt-get update -y
apt-get install -y \
  docker-ce \
  docker-ce-cli \
  containerd.io \
  docker-buildx-plugin \
  docker-compose-plugin

# Enable và start Docker
systemctl enable docker
systemctl start docker

echo "=== [3/6] Add user to docker group ==="
DEPLOY_USER="${SUDO_USER:-ubuntu}"
usermod -aG docker "$DEPLOY_USER"
echo "  User '$DEPLOY_USER' added to docker group."
echo "  NOTE: Logout/login hoặc chạy 'newgrp docker' để áp dụng."

echo "=== [4/6] Create project directories ==="
mkdir -p /opt/nestify/scripts
mkdir -p /opt/nestify/docker/nginx
mkdir -p /opt/nestify/docker/php
chown -R "$DEPLOY_USER:$DEPLOY_USER" /opt/nestify

echo "=== [5/6] Configure UFW firewall ==="
apt-get install -y ufw
ufw --force reset
ufw default deny incoming
ufw default allow outgoing
ufw allow 22/tcp   comment 'SSH'
ufw allow 80/tcp   comment 'HTTP'
ufw allow 443/tcp  comment 'HTTPS (future)'
ufw --force enable
echo "  UFW status:"
ufw status verbose

echo "=== [6/6] Done ==="
echo ""
echo "Next steps:"
echo "  1. Copy project files lên /opt/nestify/:"
echo "     scp -r docker docker-compose.yml docker-compose.prod.yml scripts user@IP:/opt/nestify/"
echo "  2. Từ workstation, copy template canonical rồi điền secrets:"
echo "     scp src/.env.example user@IP:/opt/nestify/.env"
echo "     ssh user@IP 'chmod 600 /opt/nestify/.env && nano /opt/nestify/.env'"
echo "  3. Login lại (hoặc chạy: newgrp docker)"
echo "  4. First deploy:"
echo "     cd /opt/nestify"
echo "     docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d"
echo "     docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app php artisan migrate --force"
echo "     docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app php artisan key:generate --force"
