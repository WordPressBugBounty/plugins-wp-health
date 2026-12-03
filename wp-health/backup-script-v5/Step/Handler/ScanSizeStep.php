<?php

if (!class_exists('UmbrellaScanSizeStep', false)):
    class UmbrellaScanSizeStep extends UmbrellaScanStep
    {
        protected function scanOptions()
        {
            return [
                'write_checksum_integrity' => false,
                'write_size' => true,
                'full_directory_scan' => isset($this->request['full_directory_scan']) ? $this->request['full_directory_scan'] : false,
            ];
        }
    }
endif;
