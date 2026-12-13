<dialog class="lesson-ai-declaration-dialog" data-lesson-ai-dialog aria-labelledby="lesson-ai-dialog-title" aria-describedby="lesson-ai-dialog-description">
    <div class="lesson-ai-dialog-content">
        <div class="lesson-ai-dialog-heading">
            <div>
                <p class="eyebrow">LESSON PLAN REVIEW</p>
                <h2 id="lesson-ai-dialog-title">Are you sure you want to submit?</h2>
            </div>
            <button class="lesson-ai-dialog-close" type="button" data-lesson-ai-cancel aria-label="Close declaration">&times;</button>
        </div>
        <p id="lesson-ai-dialog-description">This plan will be locked and sent to your subject coordinator for review. In line with DepEd Orders No. 003 and 016, s. 2026, declare how AI was used. By submitting, you confirm the core decisions (objectives, learning experience, and assessment) are yours and that you reviewed all AI-assisted output.</p>
        <div class="lesson-ai-dialog-fields">
            <label class="lesson-ai-dialog-field" for="lesson-ai-use-category">
                <span>AI use declaration <span aria-hidden="true">*</span></span>
                <select id="lesson-ai-use-category" data-lesson-ai-category required>
                    <option value="">Select how AI was used</option>
                    <option value="no_ai">No AI used</option>
                    <option value="guided">Guided — AI for grammar, clarity, formatting or translation only</option>
                    <option value="limited">Limited — AI organized or rephrased my own decisions</option>
                    <option value="ai_drafted">AI-drafted — I reviewed and revised an AI-generated draft</option>
                </select>
            </label>
            <label class="lesson-ai-dialog-field" data-lesson-ai-details-wrap for="lesson-ai-use-details" hidden>
                <span>AI tools and how they were used <span aria-hidden="true">*</span></span>
                <textarea id="lesson-ai-use-details" data-lesson-ai-details rows="3" maxlength="4000" placeholder="Name the tool and describe how it helped with this plan."></textarea>
                <small>Required when AI was used. Maximum 4,000 characters.</small>
            </label>
            <label class="lesson-ai-dialog-attestation">
                <input type="checkbox" data-lesson-ai-attested required>
                <span>I confirm the plan’s core decisions are mine and I reviewed all AI-assisted output.</span>
            </label>
        </div>
        <div class="lesson-ai-dialog-actions">
            <button class="button button-quiet" type="button" data-lesson-ai-cancel>Cancel</button>
            <button class="button button-primary" type="button" data-lesson-ai-confirm>Submit for review</button>
        </div>
    </div>
</dialog>
