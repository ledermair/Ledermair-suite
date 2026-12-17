#!/bin/sh
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
mysqladmin -uroot status >/dev/null 2>&1 || { (mysqld_safe > /tmp/mysqld.log 2>&1 &); for i in 1 2 3 4 5 6 7 8 9 10; do sleep 1; mysqladmin -uroot status >/dev/null 2>&1 && break; done; }
pgrep -f "php -S localhost:8080" >/dev/null || (cd /home/claude/wp/site && nohup php -S localhost:8080 > /tmp/php-server.log 2>&1 &)
echo bereit
