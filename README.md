# OpenAPI Generator using Laravel Eloquent models & Spartie Data classes

This is a fork of [https://github.com/xolvionl/laravel-data-openapi-generator](https://github.com/xolvionl/laravel-data-openapi-generator) with newer Laravel, Spartie Data, and Eloquent model supports

Generate OpenAPI specification from Laravel routes and Laravel Eloquent models & Spartie Data classes


## Install

`composer require martinpham/laravel-openapi-generator`

## Config

`php artisan vendor:publish --tag=openapi-generator`

## Generate

`php artisan openapi:generate`


## SwaggerUI

SwaggerUI will be available at `/api/openapi`
