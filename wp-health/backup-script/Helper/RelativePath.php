<?php

if (!class_exists('UmbrellaRelativePath', false)) :
    class UmbrellaRelativePath
    {
        public static function from($path, $baseDirectory)
        {
            if (rtrim((string) $baseDirectory, DIRECTORY_SEPARATOR) === '') {
                return DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR);
            }

            return str_replace($baseDirectory, '', $path);
        }
    }
endif;
