<?php

namespace App\Http\Requests;

use App\Models\SchoolYear;

class UpdateSchoolYearRequest extends StoreSchoolYearRequest
{
    protected function schoolYear(): SchoolYear
    {
        return $this->route('schoolYear');
    }
}
