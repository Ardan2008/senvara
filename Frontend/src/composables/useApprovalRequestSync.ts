import { reactive } from 'vue'
import type { ApprovalRequest } from '@/types/approval'

const latestById = reactive(new Map<number, ApprovalRequest>())

export function useApprovalRequestSync() {
  function publish(request: ApprovalRequest) {
    latestById.set(request.id, { ...request })
  }

  function latest(id: number) {
    return latestById.get(id)
  }

  return { publish, latest, latestById }
}
