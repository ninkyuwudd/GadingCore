#!/bin/bash
SHELL=/bin/bash

setup-php:
	sudo add-apt-repository ppa:ondrej/php
	sudo apt update
	sudo apt install php8.2
	sudo apt install openssl php8.2-fpm php8.2-bcmath php8.2-curl php8.2-mbstring php8.2-mysql php8.2-tokenizer php8.2-xml php8.2-zip php8.2-intl php8.2-gmp php8.2-redis php8.2-sqlite3 php8.2-gd
	php8.2 --version
	php8.2 -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
	php8.2 -r "if (hash_file('sha384', 'composer-setup.php') === 'e21205b207c3ff031906575712edab6f13eb0b361f2085f1f1237b7126d785e826a450292b6cfd1d64d92e6563bbde02') { echo 'Installer verified'; } else { echo 'Installer corrupt'; unlink('composer-setup.php'); } echo PHP_EOL;"
	php8.2 composer-setup.php
	php8.2 -r "unlink('composer-setup.php');"
	sudo mv composer.phar /usr/local/bin/composer

setup-node:
	curl -o- https://raw.githubusercontent.com/nvm-sh/nvm/v0.39.1/install.sh | bash
	source ~/.bashrc
	nvm install stable
	nvm use stable
	npm i -g yarn
	npm i -g vite

setup-nginx:
	sudo cp nginx/nginx.local /etc/nginx/sites-available/gadingmurni-api
	sudo ln -s /etc/nginx/sites-available/gadingmurni-api /etc/nginx/sites-enabled/gadingmurni-api
	sudo nginx -t
	echo "Please restart nginx if no error occured:"
	echo "`sudo service nginx restart`"

setup-mysql:
	sudo apt install mysql-server
	sudo mysql
	# echo "CREATE USER 'gadingmurni-zwapnw'@'%' IDENTIFIED BY 'password'";
	# echo "GRANT CREATE, ALTER, DROP, INSERT, UPDATE, INDEX, DELETE, SELECT, REFERENCES, RELOAD on *.* TO 'gadingmurni-zwapnw'@'%' WITH GRANT OPTION;"

setup:
	php8.2 /usr/local/bin/composer install
	yarn install
	cp .env.example .env
	sudo chgrp www-data storage/* -R
	sudo chmod 775 storage -R

# Run this after make setup and update .env
laravel:
	php8.2 artisan key:generate
	php8.2 artisan storage:link
	php8.2 artisan migrate
	php8.2 artisan db:seed

fresh-setup:
	make setup-php
	make setup-mysql
	make setup-node
	make setup-nginx
	make setup

backup-db:
	# for backup DB
	php8.2 artisan backup:run --only-db
