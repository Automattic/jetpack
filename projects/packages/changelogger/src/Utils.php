<?php
/**
 * Utilities for the changelogger tool.
 *
 * @package automattic/jetpack-changelogger
 */

namespace Automattic\Jetpack\Changelogger;

use Automattic\Jetpack\Changelog\ChangeEntry;
use Symfony\Component\Console\Helper\DebugFormatterHelper;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/**
 * Utilities for the changelogger tool.
 */
class Utils {

	/**
	 * Prefix of the names `loadAllChanges()` gives to changes from shared change files.
	 */
	const SHARED_PREFIX = 'shared:';

	/**
	 * Helper to run a process.
	 *
	 * @param string[]             $command Command to execute.
	 * @param OutputInterface      $output OutputInterface to write debug output to.
	 * @param DebugFormatterHelper $formatter Formatter to use to format debug output.
	 * @param array                $options An associative array with the following optional keys. Defaults are null unless otherwise specified.
	 *                 - cwd: (string|null) The working directory or null to use the working dir of the current PHP process.
	 *                 - env: (array|null) The environment variables or null to use the same environment as the current PHP process.
	 *                 - input: (mixed|null) The input as stream resource, scalar or \Traversable, or null for no input.
	 *                 - timeout: (float|null) The timeout in seconds or null to disable. Default 60.
	 *                 - mustRun: (boolean) If set true, an exception will be thrown if the command fails. Default false.
	 * @return Process The process, which has already been run.
	 */
	public static function runCommand( array $command, OutputInterface $output, DebugFormatterHelper $formatter, array $options = array() ) {
		$options += array(
			'cwd'     => null,
			'env'     => null,
			'input'   => null,
			'timeout' => 60,
			'mustRun' => false,
		);

		$process = new Process( $command, $options['cwd'], $options['env'], $options['input'], $options['timeout'] );
		$output->writeln(
			$formatter->start( (string) spl_object_id( $process ), $process->getCommandLine() ),
			OutputInterface::VERBOSITY_DEBUG
		);
		$func = $options['mustRun'] ? 'mustRun' : 'run';
		$process->$func(
			function ( $type, $buffer ) use ( $output, $formatter, $process ) {
				$output->writeln(
					$formatter->progress( (string) spl_object_id( $process ), $buffer, Process::ERR === $type ),
					OutputInterface::VERBOSITY_DEBUG
				);
			}
		);
		return $process;
	}

	/**
	 * Load and parse a change file to an array.
	 *
	 * Header names are normalized. The entry is returned under the empty
	 * string key.
	 *
	 * @param string $filename File to load.
	 * @param array  $diagnostics Output variable, set to an array with diagnostic data.
	 *   - warnings: An array of warning messages and applicable lines.
	 *   - lines: An array mapping headers to line numbers.
	 * @return array
	 * @throws LoadChangeFileException On error.
	 * @phan-param array{warnings:array{string,int}[],lines:array<string,int>} $diagnostics @phan-output-reference
	 */
	public static function loadChangeFile( $filename, &$diagnostics = null ) {
		$diagnostics = array(
			'warnings' => array(),
			'lines'    => array(),
		);
		'@phan-var array{warnings:array{string,int}[],lines:array<string,int>} $diagnostics';

		if ( ! file_exists( $filename ) ) {
			$ex           = new LoadChangeFileException( 'File does not exist.' );
			$ex->fileLine = null;
			throw $ex;
		}

		$fileinfo = new \SplFileInfo( $filename );
		if ( $fileinfo->getType() !== 'file' ) {
			$ex           = new LoadChangeFileException( "Expected a file, got {$fileinfo->getType()}." );
			$ex->fileLine = null;
			throw $ex;
		}
		if ( ! $fileinfo->isReadable() ) {
			$ex           = new LoadChangeFileException( 'File is not readable.' );
			$ex->fileLine = null;
			throw $ex;
		}

		error_clear_last();
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$contents = @file_get_contents( $filename );
		// @codeCoverageIgnoreStart
		if ( false === $contents ) {
			$err          = error_get_last();
			$ex           = new LoadChangeFileException( "Failed to read file: {$err['message']}" );
			$ex->fileLine = null;
			throw $ex;
		}
		// @codeCoverageIgnoreEnd

		return self::parseChange( $contents, 1, $diagnostics );
	}

	/**
	 * Parse the text of one change.
	 *
	 * @param string $contents Text to parse.
	 * @param int    $line Line number the text starts on.
	 * @param array  $diagnostics Output variable, see `loadChangeFile()`.
	 * @return array See `loadChangeFile()`.
	 * @throws LoadChangeFileException On error.
	 * @phan-param array{warnings:array{string,int}[],lines:array<string,int>} $diagnostics @phan-output-reference
	 */
	private static function parseChange( $contents, $line, &$diagnostics ) {
		$diagnostics = array(
			'warnings' => array(),
			'lines'    => array(),
		);
		$ret         = array();
		while ( preg_match( '/^([A-Z][a-zA-Z0-9-]*):((?:.|\n[ \t])*)(?:\n|$)/', $contents, $m ) ) {
			if ( isset( $diagnostics['lines'][ $m[1] ] ) ) {
				$diagnostics['warnings'][] = array(
					"Duplicate header \"{$m[1]}\", previously seen on line {$diagnostics['lines'][ $m[1] ]}.",
					$line,
				);
			} else {
				$diagnostics['lines'][ $m[1] ] = $line;
				$ret[ $m[1] ]                  = trim( preg_replace( '/(\n[ \t]+)+/', ' ', $m[2] ) );
			}
			$line    += substr_count( $m[0], "\n" );
			$contents = (string) substr( $contents, strlen( $m[0] ) );
		}

		if ( '' !== $contents && "\n" !== $contents[0] ) {
			$ex           = new LoadChangeFileException( 'Invalid header.' );
			$ex->fileLine = $line;
			throw $ex;
		}
		$diagnostics['lines'][''] = $line + strspn( $contents, "\n" );
		$ret['']                  = trim( $contents );

		return $ret;
	}

	/**
	 * Load one project's change from a shared change file.
	 *
	 * A shared change file holds one section for each distinct change. A section starts with a line
	 * naming the projects it applies to, like `[packages/foo, plugins/bar]`, and continues with the
	 * same text a change file in those projects would have.
	 *
	 * @since $$next-version$$
	 * @param string $filename File to load.
	 * @param string $slug Project to load the change for.
	 * @param array  $diagnostics Output variable, see `loadChangeFile()`.
	 * @return array|null See `loadChangeFile()`. Null if the file has no section for the project.
	 * @throws LoadChangeFileException On error.
	 */
	public static function loadSharedChange( $filename, $slug, &$diagnostics = null ) {
		foreach ( self::sharedSections( $filename ) as $section ) {
			if ( in_array( $slug, $section['slugs'], true ) ) {
				return self::parseChange( $section['contents'], $section['line'], $diagnostics );
			}
		}
		return null;
	}

	/**
	 * Split a shared change file into sections.
	 *
	 * @param string $filename File to load.
	 * @return array{slugs:string[],line:int,contents:string}[]
	 * @throws LoadChangeFileException On error.
	 */
	private static function sharedSections( $filename ) {
		// Another project's release may have used up the file since it was listed.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$contents = @file_get_contents( $filename );
		if ( false === $contents ) {
			return array();
		}
		$parts = preg_split( '!^\\[([a-z-]+/[a-z0-9-]+(?:, *[a-z-]+/[a-z0-9-]+)*)\\]\n!m', $contents, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( '' !== trim( $parts[0] ) || count( $parts ) < 3 ) {
			$ex           = new LoadChangeFileException( 'Shared change file must start with a `[type/project]` line.' );
			$ex->fileLine = 1;
			throw $ex;
		}
		$ret  = array();
		$seen = array();
		$line = 1 + substr_count( $parts[0], "\n" );
		$ct   = count( $parts );
		for ( $i = 1; $i < $ct; $i += 2 ) {
			$slugs = preg_split( '/, */', $parts[ $i ] );
			if ( array_intersect( $slugs, $seen ) ) {
				$ex           = new LoadChangeFileException( 'Project is listed twice: ' . implode( ', ', array_intersect( $slugs, $seen ) ) . '.' );
				$ex->fileLine = $line;
				throw $ex;
			}
			$seen  = array_merge( $seen, $slugs );
			$ret[] = array(
				'slugs'    => $slugs,
				'line'     => $line + 1,
				'contents' => $parts[ $i + 1 ],
			);
			$line += 1 + substr_count( $parts[ $i + 1 ], "\n" );
		}
		return $ret;
	}

	/**
	 * Delete a project's change, given its name from `loadAllChanges()`.
	 *
	 * Deleting from a shared change file leaves the other projects' changes, as they release on their own schedule.
	 *
	 * @since $$next-version$$
	 * @param string $dir Changes directory.
	 * @param string $name Change name.
	 * @return bool Success.
	 */
	public static function deleteChange( $dir, $name ) {
		$shared = Config::sharedChanges();
		if ( ! $shared || strpos( $name, self::SHARED_PREFIX ) !== 0 ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return @unlink( $dir . DIRECTORY_SEPARATOR . $name );
		}
		$path = $shared['dir'] . DIRECTORY_SEPARATOR . substr( $name, strlen( self::SHARED_PREFIX ) );

		// Projects may be processed in parallel, so take a lock and never leave a partial file for others to read.
		$lock = fopen( $shared['dir'] . '/.shared-changes', 'r' );
		flock( $lock, LOCK_EX );
		try {
			$keep = '';
			foreach ( self::sharedSections( $path ) as $section ) {
				$slugs = array_diff( $section['slugs'], array( $shared['slug'] ) );
				if ( $slugs ) {
					$keep .= '[' . implode( ', ', $slugs ) . "]\n" . $section['contents'];
				}
			}
			if ( '' === $keep ) {
				return unlink( $path );
			}
			$tmp = $shared['dir'] . '/.' . basename( $path ) . '.tmp';
			return file_put_contents( $tmp, $keep ) && rename( $tmp, $path );
		} finally {
			fclose( $lock );
		}
	}

	/**
	 * Get a timestamp for a file.
	 *
	 * @deprecated since 3.1.0
	 * @param string               $file File.
	 * @param OutputInterface      $output OutputInterface to write debug output to.
	 * @param DebugFormatterHelper $formatter Formatter to use to format debug output.
	 * @return string|null
	 * @codeCoverageIgnore
	 */
	public static function getTimestamp( $file, OutputInterface $output, DebugFormatterHelper $formatter ) {
		return self::getRepoData( $file, $output, $formatter )['timestamp'];
	}

	/**
	 * Get miscellaneous repo data for a file.
	 *
	 * @param string               $file Filepath.
	 * @param OutputInterface      $output OutputInterface to write debug output to.
	 * @param DebugFormatterHelper $formatter Formatter to use to format debug output.
	 * @param bool                 $is_shared Whether the file is a shared change file.
	 * @return array With keys 'timestamp' and 'pr-num'.
	 *
	 * phpcs:ignore Squiz.Commenting.FunctionCommentThrowTag.Missing -- Internally thrown exceptions are caught internally.
	 */
	public static function getRepoData( $file, OutputInterface $output, DebugFormatterHelper $formatter, $is_shared = false ) {
		$repo_data = array(
			'timestamp' => null,
			'pr-num'    => null,
		);

		try {
			$process = self::runCommand(
				array_merge(
					array( 'git', 'log', '-1', '--first-parent', '--name-status', '--no-renames', "--format=%cI\n%s" ),
					// A release of another project edits a shared file, so look for the commit that added it.
					$is_shared ? array( '--diff-filter=A' ) : array(),
					array( '--', $file )
				),
				$output,
				$formatter
			);
			if ( $process->isSuccessful() ) {
				$cmd_output = explode( "\n", trim( $process->getOutput() ) );

				if ( ! isset( $cmd_output[3] ) ) {
					$output->writeln(
						'Unexpected output from git: ' . $process->getOutput() . "\n",
						OutputInterface::VERBOSITY_DEBUG
					);
					throw new \Exception();
				}

				// Skip if the file was deleted.
				if ( in_array( substr( $cmd_output[3], 0, 1 ), array( 'D' ), true ) ) {
					throw new \Exception();
				} elseif ( ! in_array( substr( $cmd_output[3], 0, 1 ), array( 'A', 'M', 'T' ), true ) ) { // @codeCoverageIgnoreStart
					$output->writeln(
						'Unexpected output from git: ' . $process->getOutput() . "\n",
						OutputInterface::VERBOSITY_DEBUG
					);
					throw new \Exception();
				} // @codeCoverageIgnoreEnd

				// Timestamp.
				if ( isset( $cmd_output[0] ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/', $cmd_output[0] ) ) {
					$repo_data['timestamp'] = $cmd_output[0];
					// Normalize UTC
					if ( substr( $repo_data['timestamp'], -6 ) === '+00:00' ) {
						$repo_data['timestamp'] = substr( $repo_data['timestamp'], 0, -6 ) . 'Z'; // @codeCoverageIgnore
					}
				}

				// PR number.
				if ( isset( $cmd_output[1] ) ) {
					$matches = array();
					preg_match( '/(?:^Merge pull request #(\d+))|(?:\(#(\d+)\)$)/', $cmd_output[1], $matches );
					if ( ! empty( $matches[1] ) ) {
						$repo_data['pr-num'] = $matches[1];
					}
					if ( ! empty( $matches[2] ) ) {
						$repo_data['pr-num'] = $matches[2];
					}
				}
			}
		// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		} catch ( \Exception $ex ) { // @codeCoverageIgnore
			// Don't care.
		}

		if ( ! $repo_data['timestamp'] ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$mtime = @filemtime( $file );
			if ( false !== $mtime ) {
				$repo_data['timestamp'] = gmdate( 'Y-m-d\\TH:i:s\\Z', $mtime );
			}
		}

		return $repo_data;
	}

	/**
	 * Load the changes files into an array of ChangeEntries.
	 *
	 * @param string          $dir Changes directory.
	 * @param array           $subheadings Mapping from type codes to subheadings.
	 * @param FormatterPlugin $formatter Formatter plugin to use.
	 * @param OutputInterface $output OutputInterface to write diagnostics too.
	 * @param mixed           $files Output parameter. An array is written to this parameter, with
	 *   keys being filenames in `$dir` and values being 0 for success, 1 for warnings, 2 for errors.
	 * @param array|null      $input_options Options for the extraction.
	 *   - skip-data: (bool) Set true to skip loading PR number and timestamp.
	 *   - add-pr-num: (bool) Whether to try to read a `(#12345)`-like PR number from the git commit creating each change entry. Default false.
	 * @return ChangeEntry[] Keys are filenames in `$dir`.
	 */
	public static function loadAllChanges( $dir, array $subheadings, FormatterPlugin $formatter, OutputInterface $output, &$files = null, $input_options = null ) {
		$debugHelper = new DebugFormatterHelper();
		$files       = array();
		$ret         = array();

		$allFiles = array();
		foreach ( new \DirectoryIterator( $dir ) as $file ) {
			$name = $file->getBasename();
			if ( '.' !== $name[0] ) {
				$allFiles[ $name ] = $file->getPathname();
			}
		}
		asort( $allFiles );
		$shared = realpath( $dir ) === realpath( Config::changesDir() ) ? Config::sharedChanges() : null;
		if ( $shared ) {
			foreach ( glob( "{$shared['dir']}/*" ) as $path ) {
				$allFiles[ self::SHARED_PREFIX . basename( $path ) ] = $path;
			}
		}
		foreach ( $allFiles as $name => $path ) {
			$diagnostics = null;
			try {
				if ( strpos( $name, self::SHARED_PREFIX ) === 0 ) {
					$data = self::loadSharedChange( $path, $shared['slug'], $diagnostics );
					if ( null === $data ) {
						continue;
					}
				} else {
					$data = self::loadChangeFile( $path, $diagnostics );
				}
				$files[ $name ] = 0;
			} catch ( LoadChangeFileException $ex ) {
				$output->writeln( "<error>$name: {$ex->getMessage()}</>" );
				$files[ $name ] = 2;
				continue;
			}
			if ( $diagnostics['warnings'] ) {
				$files[ $name ] = 1;
				foreach ( $diagnostics['warnings'] as list( $msg, $line ) ) {
					$line = $line ? ":$line" : '';
					$output->writeln( "<warning>$name$line: $msg</>" );
				}
			}
			try {
				$repo_data    = empty( $input_options['skip-data'] ) ? self::getRepoData( $path, $output, $debugHelper, strpos( $name, self::SHARED_PREFIX ) === 0 ) : array(
					'pr-num'    => '',
					'timestamp' => '1970-01-01T00:00:00Z',
				);
				$ret[ $name ] = $formatter->newChangeEntry(
					array(
						'significance' => $data['Significance'] ?? null,
						'subheading'   => isset( $data['Type'] ) ? ( $subheadings[ $data['Type'] ] ?? ucfirst( $data['Type'] ) ) : null,
						'content'      => ( ! empty( $input_options['add-pr-num'] ) && $repo_data['pr-num'] && $data[''] ) ? ( $data[''] . " [#{$repo_data['pr-num']}]" ) : $data[''],
						'timestamp'    => $data['Date'] ?? $repo_data['timestamp'],
					)
				);
			} catch ( \InvalidArgumentException $ex ) {
				$output->writeln( "<error>$name: {$ex->getMessage()}</>" );
				$files[ $name ] = 2;
			}
		}

		return $ret;
	}
}
