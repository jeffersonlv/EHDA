<?php

namespace Tests\Fixtures\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * Model de teste (D11): prova o isolamento do M0 sem model de negócio.
 * A tabela "probes" é criada no beforeEach do teste.
 */
class Probe extends Model
{
    use BelongsToCompany, HasPublicUuid;

    protected $table = 'probes';

    /**
     * company_id declarado de propósito: a trait deve removê-lo.
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'company_id'];
}
