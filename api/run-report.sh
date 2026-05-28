#!/bin/bash
cd /opt/tcom-api || exit 1
/usr/bin/node generate-report.js --mode "$1" >> /var/log/tcom-report.log 2>&1
