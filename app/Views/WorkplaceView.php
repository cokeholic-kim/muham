<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\Workplace;

final class WorkplaceView
{
    private const BASE_PATH = '/workplaces';

    /**
     * @param array<int, Workplace> $workplaces 첫 번째가 기본 근무지
     */
    public function page(array $workplaces, string $csrfInput): string
    {
        $rows = '';

        foreach ($workplaces as $index => $workplace) {
            $rows .= $this->row($workplace, $index === 0, count($workplaces) > 1, $csrfInput);
        }

        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">근무지 관리</h1><p class="text-secondary mb-0">여러 곳에서 일하면 근무지를 나눠 기록하고, 근무지마다 시급과 공제 방식을 따로 정합니다.</p></div>
                <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="/payroll-settings">급여 설정</a><a class="btn btn-outline-secondary" href="/work-entries">홈</a></div>
            </div>
            <section class="border rounded-2 bg-white p-3 mb-3"><ul class="list-group mb-3">%s</ul>%s</section>',
            $rows,
            $this->createForm($csrfInput)
        );
    }

    /**
     * 근무지가 2곳 이상일 때만 보이는 선택 상자. 1곳이면 숨은 값으로 보낸다.
     *
     * @param array<int, Workplace> $workplaces
     */
    public function selectField(array $workplaces, int $selectedId, string $fieldId = 'workplaceId'): string
    {
        if (count($workplaces) <= 1) {
            return sprintf('<input type="hidden" name="workplaceId" value="%d">', $workplaces[0]->id ?? 0);
        }

        $options = '';

        foreach ($workplaces as $workplace) {
            $options .= sprintf('<option value="%d"%s>%s</option>', $workplace->id, $workplace->id === $selectedId ? ' selected' : '', $this->h($workplace->name));
        }

        return sprintf('<label class="form-label" for="%1$s">근무지</label><select class="form-select" id="%1$s" name="workplaceId">%2$s</select>', $this->h($fieldId), $options);
    }

    private function row(Workplace $workplace, bool $isDefault, bool $canDelete, string $csrfInput): string
    {
        $deleteForm = $canDelete ? sprintf(
            '<form method="post" action="%s/%d/delete" onsubmit="return confirm(\'이 근무지를 삭제할까요?\');">%s<button class="btn btn-sm btn-outline-danger" type="submit">삭제</button></form>',
            self::BASE_PATH,
            $workplace->id,
            $csrfInput
        ) : '';

        return sprintf(
            '<li class="list-group-item">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <form class="d-flex flex-grow-1 gap-2" method="post" action="%1$s/%2$d/rename">%3$s
                        <input class="form-control form-control-sm" name="name" value="%4$s" maxlength="60" aria-label="근무지 이름" required>
                        <button class="btn btn-sm btn-outline-primary text-nowrap" type="submit">이름 변경</button>
                    </form>
                    %5$s<a class="btn btn-sm btn-outline-secondary text-nowrap" href="/payroll-settings?workplace=%2$d">급여 설정</a>%6$s
                </div>
            </li>',
            self::BASE_PATH,
            $workplace->id,
            $csrfInput,
            $this->h($workplace->name),
            $isDefault ? '<span class="badge text-bg-secondary">기본</span>' : '',
            $deleteForm
        );
    }

    private function createForm(string $csrfInput): string
    {
        return sprintf(
            '<form class="row g-2 align-items-end" method="post" action="%s">%s
                <div class="col-8 col-md-6"><label class="form-label" for="newWorkplaceName">새 근무지</label><input class="form-control" id="newWorkplaceName" name="name" maxlength="60" placeholder="예: 편의점, 카페" required></div>
                <div class="col-4 col-md-2"><button class="btn btn-primary w-100" type="submit">추가</button></div>
            </form>
            <p class="small text-secondary mt-3 mb-0">근무 기록이 있는 근무지는 삭제할 수 없습니다. 기본 근무지는 근무지를 고르지 않고 저장한 기록(일괄 입력 등)이 들어가는 곳입니다.</p>',
            self::BASE_PATH,
            $csrfInput
        );
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
