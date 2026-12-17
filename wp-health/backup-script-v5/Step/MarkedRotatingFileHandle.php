<?php

if (!class_exists('UmbrellaMarkedRotatingFileHandle', false)):
    /**
     * The files of a table dumped in partitioned files (is_sql_partitioned) carry
     * the same marks as the parts of UmbrellaTablePartsDump: the format header on
     * their first line, and on their last one the end of the table or the name of
     * the file it goes on in (<table>.partN.sql, next to it).
     *
     * The marks are written past the size cap: a file can exceed it by the length
     * of its header and of its last line.
     */
    class UmbrellaMarkedRotatingFileHandle extends UmbrellaRotatingFileHandle
    {
        protected function openNextPart()
        {
            parent::openNextPart();
            $this->currentHandle->write(UmbrellaTablePartsDump::FORMAT_HEADER);
            $this->currentSize = strlen(UmbrellaTablePartsDump::FORMAT_HEADER);
        }

        protected function rotate()
        {
            $next = preg_replace('/\.sql$/', '', basename($this->basePath)) . '.part' . ($this->currentPart + 1) . '.sql';
            $this->currentHandle->write(UmbrellaTablePartsDump::TABLE_CONTINUES_IN . $next . "\n");

            parent::rotate();
        }

        public function close()
        {
            if ($this->currentHandle) {
                $this->currentHandle->write(UmbrellaTablePartsDump::TABLE_END);
            }

            parent::close();
        }
    }
endif;
