<?php namespace std\filesTransfer\controllers;

class Main extends \Controller
{
    private $sourceEnvName;

    private $targetEnvName;

    private $sourceEnvFullName;

    private $targetEnvFullName;

    private $sourceEnvConfig;

    private $targetEnvConfig;

    private $log;

    public function __create()
    {
        $this->log = \std\log('std/files_transfer');

        if ($direction = $this->data('direction')) {
            if ($envs = $this->parseDirection($direction)) {
                [$this->sourceEnvName, $this->targetEnvName] = $envs;
            }
        } else {
            $this->sourceEnvName = trim((string)$this->data('source'));
            $this->targetEnvName = trim((string)$this->data('target'));
        }

        $errors = [];

        if (!$this->sourceEnvName) {
            $errors[] = 'source not defined';
        } else {
            $this->sourceEnvFullName = app()->getEnvFullName($this->sourceEnvName);
            $this->sourceEnvConfig = app()->getEnvConfig($this->sourceEnvName);
        }

        if (!$this->targetEnvName) {
            $errors[] = 'target not defined';
        } else {
            $this->targetEnvFullName = app()->getEnvFullName($this->targetEnvName);
            $this->targetEnvConfig = app()->getEnvConfig($this->targetEnvName);
        }

        if (!$errors) {
            if ($this->sourceEnvFullName == $this->targetEnvFullName) {
                $errors[] = 'source and target are same';
            }
        }

        if ($errors) {
            $errorLines = [];

            foreach ($errors as $n => $error) {
                $errorLines[] = ($n > 0 ? str_repeat(' ', 32) : '') . $error;
            }

            $this->log->row('\1;error:\; ' . implode("\n", $errorLines) . '\239;');

            $this->lock($error);
        }
    }

    private function parseDirection($direction)
    {
        $direction = preg_replace('/\s+/', ' ', trim($direction));

        $exploded = explode(' ', $direction);

        if (count($exploded) == 2) {
            return $exploded;
        }
    }

    public function run()
    {
        start_time($this->_nodeId());

        $sourceEnvFullName = $this->sourceEnvFullName;
        $targetEnvFullName = $this->targetEnvFullName;

        $currentEnvFullName = app()->getEnvFullName();

        $paths = l2a($this->data('paths'));
        diff($paths, '');

        if (count($paths)) {
            $this->log->sep(2);
            $this->log->row('\39;' . $sourceEnvFullName . ' \197;' . $targetEnvFullName . '\;');

            $sourceIsRemote = $sourceEnvFullName != $currentEnvFullName;
            $targetIsRemote = $targetEnvFullName != $currentEnvFullName;

            $sourceHost = ap($this->sourceEnvConfig, 'env/host');
            $targetHost = ap($this->targetEnvConfig, 'env/host');

            $sameHost = $sourceHost == $targetHost;

            if ($sourceIsRemote && $targetIsRemote) { // R1-R2
                if ($sameHost) {
                    $pattern = 'ssh {source_ssh} rsync -r {source_path} {target_path}';
                } else {
                    $pattern = 'ssh {source_ssh} rsync -rz {source_path} {target_ssh}:{target_path}';
                }
            } else {
                if ($sameHost) {
                    $pattern = 'rsync -r {source_path} {target_path}';
                } else {
                    if ($sourceIsRemote) { // R-L
                        $pattern = 'rsync -rz {source_ssh}:{source_path} {target_path}';
                    } else { // L-R
                        $pattern = 'rsync -rz --mkpath {source_path} {target_ssh}:{target_path}';
                    }
                }
            }

            $sourceRoot = $this->getRoot($this->sourceEnvConfig, $sourceIsRemote);
            $targetRoot = $this->getRoot($this->targetEnvConfig, $targetIsRemote);

            $sourceSsh = $this->getSsh($this->sourceEnvConfig);
            $targetSsh = $this->getSsh($this->targetEnvConfig);

            foreach ($paths as $path) {
                $sourcePath = '/' . path($sourceRoot, $path);
                $targetPath = '/' . path($targetRoot, path_slice($path, 0, -1)) . '/';

                $command = strtr($pattern, [
                    '{source_ssh}'  => $sourceSsh,
                    '{target_ssh}'  => $targetSsh,
                    '{source_path}' => $sourcePath,
                    '{target_path}' => $targetPath,
                ]);

                if ($command) {
                    $this->log->row('\239;' . str_replace($path, '\227;' . $path . '\239;', $command));

                    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);

                    if (is_resource($process)) {
                        $errorLines = [];

                        while ($line = fgets($pipes[2])) {
                            if ($errorLines) {
                                $line = str_repeat(' ', 32) . $line;
                            }

                            $errorLines[] = $line;
                        }

                        if ($errorLines) {
                            $this->log->row('\1;error:\; ' . implode($errorLines) . '\239;');
                        }

                        proc_close($process);
                    }
                }
            }

            return [
                'source'   => $sourceEnvFullName,
                'target'   => $targetEnvFullName,
                'command'  => $command,
                'duration' => end_time($this->_nodeId(), true),
            ];
        }
    }

    private function getSsh($config)
    {
        return ap($config, 'env/user') . '@' . ap($config, 'env/host');
    }

    private function getRoot($config, $isRemote)
    {
        if ($isRemote) {
            return ap($config, 'app/root');
        } else {
            if (ap($config, 'docker/use')) {
                return ap($config, 'docker/services/php/root');
            } else {
                return ap($config, 'app/root');
            }
        }
    }
}
