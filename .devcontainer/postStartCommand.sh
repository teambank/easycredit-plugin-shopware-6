#!/usr/bin/env bash

ln -sfn /var/www/html /var/www/html/custom/plugins/EasyCreditRatenkauf/shopware

cd /var/www/html/custom/plugins/EasyCreditRatenkauf
bash scripts/install-git-hooks.sh
