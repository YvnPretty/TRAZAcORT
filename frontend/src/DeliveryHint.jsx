import { deliveryHint } from './portalFilters'
export function DeliveryHint({ project }) {
  const hint = deliveryHint(project)
  return hint && <p className={'delivery-hint delivery-' + hint.tone}>{hint.text}</p>
}
