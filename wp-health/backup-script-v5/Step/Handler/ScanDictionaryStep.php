<?php

if (!class_exists('UmbrellaScanDictionaryStep', false)):
    class UmbrellaScanDictionaryStep extends UmbrellaScanStep
    {
        protected function scanOptions()
        {
            return [
                'write_checksum_integrity' => true,
                'flag_updated_files' => false,
            ];
        }
    }
endif;
