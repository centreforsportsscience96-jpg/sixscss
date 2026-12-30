// Serves /api/register, /api/onboard, /api/coach-registration, /api/users and /api/permissions.
// Vercel's free plan allows 12 functions and every file in api/ is one, so add new endpoints to server/apiRouter.js.
import { vercelApiHandler } from '../server/vercelAdapter.js';

export default vercelApiHandler;
