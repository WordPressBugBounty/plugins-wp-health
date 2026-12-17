<?php

if (!class_exists('UmbrellaFileExclusion', false)):
	class UmbrellaFileExclusion
	{
		const RESTORE_RUNNER_PATTERN = '/^wp-umbrella-restore-[0-9a-f]{32}\.php$/D';

		const ROOT_ROUTER_PATTERN = '/^wp-umbrella-router-[0-9a-f]{32}\.php$/D';

		/**
		 * Check if a file should be excluded from the scan.
		 *
		 * A bare pattern matches the file name anywhere in the tree, which is what
		 * this list has always meant. A pattern prefixed with ^ matches only the
		 * file sitting at the root, the same convention the directory exclusions
		 * use: a name we drop at the root must not take a customer's own file of
		 * the same name out of their backup.
		 *
		 * The restoration runner deposited under a random name, and the root
		 * router the plugin keeps under one, are excluded wherever they live,
		 * whatever the list.
		 *
		 * @param string $filePath Absolute path of the file
		 * @param string $baseDirectory Absolute path of the scan root
		 * @param array $excludedFiles List of patterns
		 * @return bool True if the file should be skipped
		 */
		public static function isExcluded($filePath, $baseDirectory, array $excludedFiles)
		{
			$basename = basename($filePath);

			if (preg_match(self::RESTORE_RUNNER_PATTERN, $basename) === 1
				|| preg_match(self::ROOT_ROUTER_PATTERN, $basename) === 1
			) {
				return true;
			}

			$root = rtrim((string) $baseDirectory, DIRECTORY_SEPARATOR);

			foreach ($excludedFiles as $excluded) {
				if (strpos($excluded, '^') !== 0) {
					if ($excluded === $basename) {
						return true;
					}

					continue;
				}

				if ((string) $baseDirectory === '') {
					continue;
				}

				if (UmbrellaRelativePath::from($filePath, $root) === DIRECTORY_SEPARATOR . substr($excluded, 1)) {
					return true;
				}
			}

			return false;
		}
	}
endif;
